<?php

namespace Core;

/**
 * Error and exception handler.
 */
class Error
{
    /** Request keys whose values are never written to the log. */
    private const SENSITIVE_KEYS = ['passwd', 'cpasswd', 'currentpasswd', 'password', 'cpassword', 'code', 'token', 'key_access', 'session_token', 'jwt_token', 'totp_pending_secret', 'PHPSESSID'];

    /**
     * Error handler. Convert all errors to Exceptions by throwing an ErrorException.
     *
     * @param int $level  Error level
     * @param string $message  Error message
     * @param string $file  Filename the error was raised in
     * @param int $line  Line number in the file
     *
     * @return void
     */
    public static function errorHandler($level, $message, $file, $line)
    {
        if (error_reporting() & $level) {  // keeps the @ operator working
            throw new \ErrorException($message, 0, $level, $file, $line);
        }
    }

    /**
     * Exception handler.
     *
     * @param \Throwable $exception  The exception
     *
     * @return void
     */
    public static function exceptionHandler($exception)
    {
        $code = $exception->getCode();
        if (!in_array($code, [401, 403, 404, 429], true)) {
            $code = 500;
        }
        http_response_code($code);

        if (\App\Config::SHOW_ERRORS) {
            echo "<h1>Fatal error</h1>";
            echo "<p>Uncaught exception: '" . get_class($exception) . "'</p>";
            echo "<p>Message: '" . htmlspecialchars($exception->getMessage()) . "'</p>";
            echo "<p>Stack trace:<pre>" . htmlspecialchars($exception->getTraceAsString()) . "</pre></p>";
            echo "<p>Thrown in '" . $exception->getFile() . "' on line " . $exception->getLine() . "</p>";
            die();
        }

        if ($code === 500) {
            $log = dirname(__DIR__) . '/logs/' . date('Y-m-d') . '.txt';
            ini_set('error_log', $log);

            $message = "Uncaught exception: '" . get_class($exception) . "'";
            $message .= " with message '" . $exception->getMessage() . "'";
            $message .= "\nStack trace: " . $exception->getTraceAsString();
            $message .= "\nThrown in '" . $exception->getFile() . "' on line " . $exception->getLine();
            $message .= "\n URI: " . ($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . ($_SERVER['REQUEST_URI'] ?? '');
            $message .= "\n User agent: " . ($_SERVER['HTTP_USER_AGENT'] ?? "not found");
            $message .= "\n Request: " . json_encode(self::redact(['GET' => $_GET, 'POST' => $_POST]), JSON_PRETTY_PRINT);
            $message .= "\n Account: " . ($_SESSION['account_id'] ?? 'guest');
            $message .= "\n\n";
            error_log($message);
        }

        $isApi = isset($_SERVER['REDIRECT_URL']) && strpos($_SERVER['REDIRECT_URL'], "api") !== false;
        if (!$isApi) {
            View::renderTemplate($code === 500 ? "500.html" : "404.html");
            return;
        }

        header('Content-Type: application/json');
        // Client errors carry a message meant for the user; server errors never leak internals.
        $message = $code === 500 ? 'Ocorreu um erro inesperado.' : $exception->getMessage();
        echo json_encode(['status' => 'error', 'status-message' => $message]);
    }

    /**
     * Replaces sensitive values (passwords, codes, tokens) before logging.
     * @param array $data
     * @return array
     */
    private static function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = self::redact($value);
            } elseif (in_array((string) $key, self::SENSITIVE_KEYS, true)) {
                $data[$key] = '[redacted]';
            }
        }
        return $data;
    }
}
