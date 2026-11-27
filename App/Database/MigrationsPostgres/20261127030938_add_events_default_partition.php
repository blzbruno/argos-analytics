<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Makes event ingestion independent of the partition cron:
 *  - creates `events_default`, which receives events of months that have no partition yet;
 *  - creates the partitions of the current and the next month.
 *
 * App\Models\Tracking\EventsApi::ensureNextPartition() (route /cronTrackingPartitions) keeps
 * creating monthly partitions and moves rows out of `events_default` when it does.
 */
final class AddEventsDefaultPartition extends AbstractMigration
{
    public function up(): void
    {
        $this->execute("CREATE TABLE IF NOT EXISTS events_default PARTITION OF events DEFAULT");

        foreach (['first day of this month', 'first day of next month'] as $reference) {
            $start = (new DateTimeImmutable($reference))->setTime(0, 0);
            $end = $start->modify('+1 month');
            $from = $start->format('Y-m-d');
            $to = $end->format('Y-m-d');
            $name = 'events_y' . $start->format('Y') . 'm' . $start->format('m');

            $exists = $this->fetchRow("SELECT to_regclass('{$name}') IS NOT NULL AS existe");
            if (empty($exists['existe'])) {
                $this->execute("CREATE TABLE {$name} (LIKE events INCLUDING DEFAULTS INCLUDING CONSTRAINTS)");
                $this->execute("INSERT INTO {$name} SELECT * FROM events_default WHERE created >= '{$from}' AND created < '{$to}'");
                $this->execute("DELETE FROM events_default WHERE created >= '{$from}' AND created < '{$to}'");
                $this->execute("ALTER TABLE events ATTACH PARTITION {$name} FOR VALUES FROM ('{$from}') TO ('{$to}')");
            }
        }
    }

    public function down(): void
    {
        $row = $this->fetchRow("SELECT COUNT(*) AS total FROM events_default");
        if ((int) $row['total'] > 0) {
            throw new RuntimeException('events_default still has rows; create the matching monthly partitions before rolling back.');
        }
        $this->execute("DROP TABLE IF EXISTS events_default");
    }
}
