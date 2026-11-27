<?php

namespace App\Tests\UnitTests;

use App\Models\CrudInit;
use App\Models\TwoFactorApi;
use PHPUnit\Framework\TestCase;
use PragmaRX\Google2FA\Google2FA;

/**
 * TOTP enrollment/verification (App\Models\TwoFactorApi) without a database: persistence is
 * replaced by an in-memory CrudInit that only records update() calls.
 */
class TwoFactorApiTest extends TestCase
{
    private const SECRET_KEY = 'test-secret-key-with-at-least-32-characters';

    /** @var array<int, array{table: string, data: array, conditions: array}> */
    private array $updates = [];
    private TwoFactorApi $twoFactor;
    private Google2FA $google2fa;

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->updates = [];
        $updates = &$this->updates;

        $fakeDb = new class($updates) extends CrudInit {
            private array $log;
            public function __construct(array &$log)
            {
                $this->log = &$log;
            }
            public function update($table, $data, $conditions)
            {
                $this->log[] = ['table' => $table, 'data' => $data, 'conditions' => $conditions];
                return true;
            }
        };

        $this->twoFactor = new TwoFactorApi($fakeDb, self::SECRET_KEY);
        $this->google2fa = new Google2FA();
    }

    /**
     * Enrolls account 7 and returns the stored row plus the plain secret and recovery codes.
     * @return array{account: array, secret: string, recovery: string[]}
     */
    private function enroll(): array
    {
        $secret = $this->google2fa->generateSecretKey(32);
        $_SESSION['totp_pending_secret'] = $secret;

        $result = $this->twoFactor->confirmSetup(7, $this->google2fa->getCurrentOtp($secret));
        $this->assertSame('success', $result['status']);

        $saved = end($this->updates)['data'];
        $account = [
            'account_id' => 7,
            'totp_secret' => $saved['totp_secret'],
            'totp_enabled_at' => $saved['totp_enabled_at'],
            'totp_recovery_codes' => $saved['totp_recovery_codes'],
            'totp_last_timestamp' => 0,
        ];
        return ['account' => $account, 'secret' => $secret, 'recovery' => $result['recovery_codes']];
    }

    public function testConfirmSetupStoresEncryptedSecretAndReturnsRecoveryCodes(): void
    {
        $enrolled = $this->enroll();
        $saved = end($this->updates);

        $this->assertSame('accounts', $saved['table']);
        $this->assertSame(['account_id' => 7], $saved['conditions']);
        $this->assertNotSame($enrolled['secret'], $saved['data']['totp_secret'], 'secret must not be stored in plain text');
        $this->assertStringNotContainsString($enrolled['secret'], $saved['data']['totp_secret']);
        $this->assertCount(TwoFactorApi::RECOVERY_CODES, $enrolled['recovery']);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{5}-[A-Z0-9]{5}$/', $enrolled['recovery'][0]);
        $this->assertArrayNotHasKey('totp_pending_secret', $_SESSION);
        $this->assertTrue($this->twoFactor->isEnrolled($enrolled['account']));
    }

    public function testConfirmSetupRejectsWrongCode(): void
    {
        $_SESSION['totp_pending_secret'] = $this->google2fa->generateSecretKey(32);
        $result = $this->twoFactor->confirmSetup(7, '000000');
        $this->assertSame('error', $result['status']);
        $this->assertSame([], $this->updates);
    }

    public function testConfirmSetupWithoutPendingSecretFails(): void
    {
        $this->assertSame('error', $this->twoFactor->confirmSetup(7, '123456')['status']);
    }

    public function testVerifyAcceptsCurrentCode(): void
    {
        $enrolled = $this->enroll();
        $this->assertTrue($this->twoFactor->verify($enrolled['account'], $this->google2fa->getCurrentOtp($enrolled['secret'])));
    }

    public function testVerifyRejectsWrongCode(): void
    {
        $enrolled = $this->enroll();
        $current = $this->google2fa->getCurrentOtp($enrolled['secret']);
        $wrong = str_pad((string) (((int) $current + 1) % 1000000), 6, '0', STR_PAD_LEFT);
        $this->assertFalse($this->twoFactor->verify($enrolled['account'], $wrong));
    }

    public function testVerifyRejectsReplayOfAnAlreadyUsedCode(): void
    {
        $enrolled = $this->enroll();
        $code = $this->google2fa->getCurrentOtp($enrolled['secret']);

        $this->assertTrue($this->twoFactor->verify($enrolled['account'], $code));
        $account = $enrolled['account'];
        $account['totp_last_timestamp'] = end($this->updates)['data']['totp_last_timestamp'];

        $this->assertFalse($this->twoFactor->verify($account, $code));
    }

    public function testVerifyFailsWhenSecretWasEncryptedWithAnotherKey(): void
    {
        $enrolled = $this->enroll();
        $otherKey = new TwoFactorApi(null, 'another-secret-key-with-at-least-32-chars');
        $this->assertFalse($otherKey->verify($enrolled['account'], $this->google2fa->getCurrentOtp($enrolled['secret'])));
    }

    public function testRecoveryCodeWorksOnlyOnce(): void
    {
        $enrolled = $this->enroll();
        $code = strtolower($enrolled['recovery'][3]);

        $this->assertTrue($this->twoFactor->verify($enrolled['account'], $code));

        $account = $enrolled['account'];
        $account['totp_recovery_codes'] = end($this->updates)['data']['totp_recovery_codes'];
        $this->assertCount(TwoFactorApi::RECOVERY_CODES - 1, json_decode($account['totp_recovery_codes'], true));
        $this->assertFalse($this->twoFactor->verify($account, $code));
    }

    public function testNotEnrolledAccountNeverVerifies(): void
    {
        $this->assertFalse($this->twoFactor->verify(['account_id' => 1, 'totp_secret' => null, 'totp_enabled_at' => null], '123456'));
    }

    public function testRecoveryCodesAreUnique(): void
    {
        $codes = $this->twoFactor->generateRecoveryCodes();
        $this->assertCount(TwoFactorApi::RECOVERY_CODES, array_unique($codes));
    }
}
