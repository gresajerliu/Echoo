<?php
/**
 * =====================================================================
 * ECHOO · backend/lib/errors.php — exceptions, error handlers, logging
 * ---------------------------------------------------------------------
 * WHAT:  1) Three exception classes the API throws on purpose:
 *           EchooHttpException       → "403 you can't do that", "404 ..."
 *           EchooValidationException → 422 with one message per form field
 *           EchooPaymentException    → 402 the demo card was declined
 *        2) set_error_handler: turns PHP warnings into exceptions so they
 *           can't be silently ignored.
 *        3) set_exception_handler: last safety net — answers with a calm
 *           JSON "500" instead of a white page or a stack trace.
 *        4) echoo_log_error(): writes ONE line of metadata per error to
 *           backend/storage/logs/echoo.log.
 * WHY:   A user should never see SQL, file paths or passwords in an error.
 *        The developer still needs to know what failed and where — so the
 *        details go to a private log, and the browser gets a short message.
 * COURSE: Java 10 (exceptions, try/catch/finally, set_error_handler,
 *        restore_error_handler, error-tools.php: log type, code, file
 *        basename and line — never the message, SQL or POST data).
 * CONNECTS TO:
 *        * bootstrap.php calls echoo_install_error_handlers().
 *        * api/index.php catches these exceptions and turns them into
 *          JSON with the right HTTP status (lib/http.php).
 *        * actions.php / validate.php throw them.
 * =====================================================================
 */
declare(strict_types=1);

/** A planned error with an HTTP status code, e.g. 401, 403, 404, 409. */
class EchooHttpException extends RuntimeException
{
    public function __construct(private int $status, string $publicMessage)
    {
        // The message here is SAFE to show to the user — write it that way.
        parent::__construct($publicMessage, $status);
    }

    public function status(): int
    {
        return $this->status;
    }
}

/** A form was filled in wrongly. Carries field => message pairs (HTTP 422). */
class EchooValidationException extends EchooHttpException
{
    /** @param array<string,string> $errors */
    public function __construct(private array $errors)
    {
        // The first message is shown under the form in the frontend.
        $first = (string)(array_values($errors)[0] ?? 'Please check the form.');
        parent::__construct(422, $first);
    }

    /** @return array<string,string> */
    public function errors(): array
    {
        return $this->errors;
    }
}

/**
 * The (demo) payment was refused — HTTP 402 "Payment Required".
 * Thrown by echoo_charge_demo_card() for the "declined" test cards.
 * api/index.php has its own catch block for it, so a refused card is
 * logged under context "payment" (metadata only, never the card number)
 * and the checkout page can show the reason next to the card field.
 */
class EchooPaymentException extends EchooHttpException
{
    public function __construct(string $publicMessage, private string $reason = 'card_declined')
    {
        parent::__construct(402, $publicMessage);
    }

    /** Short machine-readable reason, e.g. "card_declined" or "insufficient_funds". */
    public function reason(): string
    {
        return $this->reason;
    }
}

/**
 * Writes one line about an error to the private log file.
 * Only METADATA is stored (type, code, file name, line, context label),
 * exactly as in Java 10 — never the error message itself, because a PDO
 * message can contain SQL or user data.
 */
function echoo_log_error(Throwable $error, string $context = 'general'): bool
{
    $context = substr(preg_replace('/[^a-zA-Z0-9_.-]/', '_', $context) ?? 'error', 0, 40);
    $dir = echoo_storage_path('logs');
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        error_log('ECHOO: could not create the private log folder');
        return false;
    }
    $type = preg_replace('/[^a-zA-Z0-9_\\\\]/', '', get_class($error));
    $code = substr(preg_replace('/[^0-9A-Za-z_-]/', '', (string)$error->getCode()) ?? '', 0, 20);
    $file = substr(preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($error->getFile())) ?? 'file', 0, 80);
    $line = sprintf(
        '[%s] context=%s type=%s code=%s file=%s line=%d%s',
        gmdate('Y-m-d\TH:i:s\Z'),
        $context,
        $type,
        $code === '' ? '0' : $code,
        $file,
        $error->getLine(),
        PHP_EOL
    );
    // FILE_APPEND + LOCK_EX: two requests at once can't mix their lines (Java 4).
    return @file_put_contents($dir . DIRECTORY_SEPARATOR . 'echoo.log', $line, FILE_APPEND | LOCK_EX) !== false;
}

/**
 * Switches on the global handlers. Called once by bootstrap.php.
 */
function echoo_install_error_handlers(): void
{
    // Warnings/notices (e.g. reading a missing array key) become
    // ErrorException, so the normal try/catch in the router handles them.
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        if (!(error_reporting() & $severity)) {
            return false; // silenced with @ — let PHP ignore it
        }
        throw new ErrorException($message, 0, $severity, $file, $line);
    });

    // Anything nobody caught ends here: log it and send a generic 500.
    set_exception_handler(static function (Throwable $error): void {
        echoo_log_error($error, 'uncaught');
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, 'Error: ' . get_class($error) . ' (see backend/storage/logs/echoo.log)' . PHP_EOL);
            exit(1);
        }
        if (!headers_sent()) {
            echoo_send_json(500, ['ok' => false, 'error' => 'Something went wrong on the server. Please try again.']);
        }
    });
}
