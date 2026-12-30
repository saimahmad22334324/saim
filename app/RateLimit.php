<?php
declare(strict_types=1);

/**
 * File-based sliding-window rate limiter (no Redis, no database).
 * Good enough to stop a public chat widget from burning API credit.
 */
final class RateLimit
{
    private string $dir;

    public function __construct(?string $dir = null)
    {
        $this->dir = $dir ?? BASE_PATH . '/storage/ratelimit';
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0775, true);
        }
    }

    /**
     * Register one hit for $key.
     *
     * @return array{allowed:bool,remaining:int,retry_after:int}
     */
    public function hit(string $key, int $limit = 30, int $windowSeconds = 600): array
    {
        $file = $this->dir . '/' . hash('sha256', $key) . '.json';
        $now = time();
        $hits = [];

        $fh = @fopen($file, 'c+');
        if ($fh === false) {
            // Never break the feature because of a filesystem problem.
            return ['allowed' => true, 'remaining' => $limit, 'retry_after' => 0];
        }
        flock($fh, LOCK_EX);
        $raw = stream_get_contents($fh);
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                foreach ($decoded as $ts) {
                    if (is_int($ts) && $ts > $now - $windowSeconds) {
                        $hits[] = $ts;
                    }
                }
            }
        }

        $allowed = count($hits) < $limit;
        $retryAfter = 0;
        if ($allowed) {
            $hits[] = $now;
        } elseif ($hits !== []) {
            $retryAfter = max(1, ($hits[0] + $windowSeconds) - $now);
        }

        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode(array_values($hits)));
        fflush($fh);
        flock($fh, LOCK_UN);
        fclose($fh);

        return [
            'allowed' => $allowed,
            'remaining' => max(0, $limit - count($hits)),
            'retry_after' => $retryAfter,
        ];
    }
}