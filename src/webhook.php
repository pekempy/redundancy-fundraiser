<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Queues a webhook event instead of calling it inline. scripts/process_webhook_queue.php
 * sends them one at a time in the background, so checkout/admin requests never
 * block on Apps Script's cold starts or LockService contention.
 */
function enqueue_webhook(PDO $pdo, string $event, array $payload): void
{
    $pdo->prepare('
        INSERT INTO webhook_queue (event, payload, created_at)
        VALUES (:event, :payload, :created)
    ')->execute([
        'event' => $event,
        'payload' => json_encode(['event' => $event] + $payload),
        'created' => gmdate('Y-m-d H:i:s'),
    ]);
}

/**
 * POSTs a JSON payload to a webhook URL (e.g. a Google Apps Script Web App).
 * Apps Script responds with a 302 to a googleusercontent.com content URL, so
 * redirects must be followed to see the real result. The timeout is very
 * generous: cold starts take several seconds, and the receiving script may
 * itself wait up to 30s on a LockService lock when requests land close
 * together, plus Google's own occasional slow responses. Also lifts PHP's
 * own max_execution_time (30s by default under Apache), which would
 * otherwise kill this request before curl's own timeout ever got a chance.
 * Returns whether it succeeded; failures are logged instead of swallowed.
 */
function send_webhook(string $url, array $payload): bool
{
    set_time_limit(180);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT => 120,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
    ]);
    $response = curl_exec($ch);
    $error = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $ok = $response !== false && $error === '' && $httpCode >= 200 && $httpCode < 300;
    if ($ok) {
        $decoded = json_decode((string) $response, true);
        if (is_array($decoded) && array_key_exists('ok', $decoded) && $decoded['ok'] === false) {
            $ok = false;
            $error = 'remote reported failure: ' . (string) ($decoded['error'] ?? 'unknown');
        }
    }

    if (!$ok) {
        log_webhook_failure($url, $payload, $error, $httpCode, is_string($response) ? $response : '');
    }

    return $ok;
}

function log_webhook_failure(string $url, array $payload, string $curlError, int $httpCode, string $response): void
{
    $logPath = root_path('logs/webhook.log');
    $dir = dirname($logPath);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    $line = sprintf(
        "[%s] FAILED url=%s http=%d curl_error=%s event=%s response=%s\n",
        gmdate('Y-m-d H:i:s'),
        $url,
        $httpCode,
        $curlError !== '' ? $curlError : 'none',
        $payload['event'] ?? 'unknown',
        substr($response, 0, 300)
    );
    file_put_contents($logPath, $line, FILE_APPEND);
}
