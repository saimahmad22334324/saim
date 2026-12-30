<?php
declare(strict_types=1);

/**
 * Dependency-free mailer: raw SMTP (ssl / starttls), falling back to mail(),
 * and finally to a local log so nothing is ever lost.
 */
final class Mailer
{
    public static function isConfigured(): bool
    {
        if (SMTP_HOST === '') {
            return false;
        }
        /* a username without a password (or vice versa) cannot authenticate */
        if (SMTP_USER !== '' && SMTP_PASS === '') {
            return false;
        }
        if (SMTP_PASS !== '' && SMTP_USER === '') {
            return false;
        }
        return true;
    }

    /**
     * @param array<int,array{name:string,type:string,data:string}> $attachments
     * @return array{ok:bool,transport:string,error:?string}
     */
    public static function send(
        string $to,
        string $subject,
        string $textBody,
        string $htmlBody = '',
        array $attachments = []
    ): array {
        $to = trim($to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'transport' => 'none', 'error' => 'invalid_recipient'];
        }
        $from = MAIL_FROM !== '' ? MAIL_FROM : ('no-reply@' . self::domain());
        $mime = self::buildMime($to, $from, $subject, $textBody, $htmlBody, $attachments);

        if (self::isConfigured()) {
            $result = self::smtp($to, $from, $mime);
            if ($result['ok']) {
                self::audit($to, $subject, 'smtp', true, null);
                return ['ok' => true, 'transport' => 'smtp', 'error' => null];
            }
            self::audit($to, $subject, 'smtp', false, $result['error']);
            storage_append('mail-errors.jsonl', [
                'at' => date('c'),
                'to' => $to,
                'subject' => $subject,
                'error' => $result['error'],
            ]);
        }

        if (function_exists('mail')) {
            $headers = [
                'From: ' . self::encodeName(MAIL_FROM_NAME) . ' <' . $from . '>',
                'Reply-To: ' . self::encodeName(MAIL_FROM_NAME) . ' <' . $from . '>',
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: 8bit',
            ];
            if (@mail($to, self::encodeHeader($subject), $textBody, implode("\r\n", $headers))) {
                self::audit($to, $subject, 'mail', true, null);
                return ['ok' => true, 'transport' => 'mail', 'error' => null];
            }
        }

        self::audit($to, $subject, 'log', false, 'no_transport');
        storage_append('mail.log', [
            'at' => date('c'),
            'to' => $to,
            'subject' => $subject,
            'text' => $textBody,
            'attachments' => array_map(static fn (array $a): string => $a['name'], $attachments),
        ]);
        return ['ok' => false, 'transport' => 'log', 'error' => 'no_transport'];
    }

    /* ------------------------------------------------------------------ */

    /**
     * @param array<int,array{name:string,type:string,data:string}> $attachments
     */
    private static function buildMime(
        string $to,
        string $from,
        string $subject,
        string $text,
        string $html,
        array $attachments
    ): string {
        $mixed = 'hh_' . bin2hex(random_bytes(8));
        $alt = 'hh_' . bin2hex(random_bytes(8));

        $head = [
            'Date: ' . date('r'),
            'From: ' . self::encodeName(MAIL_FROM_NAME) . ' <' . $from . '>',
            'Reply-To: ' . self::encodeName(MAIL_FROM_NAME) . ' <' . $from . '>',
            'To: <' . $to . '>',
            'Subject: ' . self::encodeHeader($subject),
            'Message-ID: <' . bin2hex(random_bytes(10)) . '@' . self::domain() . '>',
            'MIME-Version: 1.0',
            'X-Mailer: ' . SITE_NAME . ' appointments',
        ];

        if ($attachments === []) {
            $head[] = 'Content-Type: multipart/alternative; boundary="' . $alt . '"';
            return implode("\r\n", $head) . "\r\n\r\n" . self::alternativeBody($alt, $text, $html);
        }

        $head[] = 'Content-Type: multipart/mixed; boundary="' . $mixed . '"';
        $body = '--' . $mixed . "\r\n"
            . 'Content-Type: multipart/alternative; boundary="' . $alt . '"' . "\r\n\r\n"
            . self::alternativeBody($alt, $text, $html) . "\r\n";

        foreach ($attachments as $file) {
            $body .= '--' . $mixed . "\r\n"
                . 'Content-Type: ' . $file['type'] . '; name="' . $file['name'] . '"' . "\r\n"
                . 'Content-Transfer-Encoding: base64' . "\r\n"
                . 'Content-Disposition: attachment; filename="' . $file['name'] . '"' . "\r\n\r\n"
                . chunk_split(base64_encode($file['data']), 76, "\r\n") . "\r\n";
        }
        $body .= '--' . $mixed . "--\r\n";

        return implode("\r\n", $head) . "\r\n\r\n" . $body;
    }

    private static function alternativeBody(string $boundary, string $text, string $html): string
    {
        $out = '--' . $boundary . "\r\n"
            . 'Content-Type: text/plain; charset=UTF-8' . "\r\n"
            . 'Content-Transfer-Encoding: 8bit' . "\r\n\r\n"
            . $text . "\r\n\r\n";
        if ($html !== '') {
            $out .= '--' . $boundary . "\r\n"
                . 'Content-Type: text/html; charset=UTF-8' . "\r\n"
                . 'Content-Transfer-Encoding: 8bit' . "\r\n\r\n"
                . $html . "\r\n\r\n";
        }
        return $out . '--' . $boundary . "--\r\n";
    }

    private static function domain(): string
    {
        /* Message-ID / EHLO must carry a real-looking domain: never localhost or a raw IP. */
        $candidates = [
            (string) (Env::get('MAIL_DOMAIN') ?? ''),
        ];
        if (MAIL_FROM !== '' && str_contains(MAIL_FROM, '@')) {
            $candidates[] = substr(strrchr(MAIL_FROM, '@') ?: '', 1);
        }
        $candidates[] = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $candidates[] = 'thehelpinghands.pk';

        foreach ($candidates as $host) {
            $host = strtolower(trim($host));
            $host = preg_replace('/^www\./', '', $host) ?? $host;
            $host = preg_replace('/:\d+$/', '', $host) ?? $host;
            if ($host === '' || str_contains($host, 'localhost') || str_contains($host, '127.0.0.1')) {
                continue;
            }
            if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
                continue;   // bare IP address - not acceptable in Message-ID
            }
            if (!preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $host)) {
                continue;   // must be a dotted hostname
            }
            return $host;
        }
        return 'thehelpinghands.pk';
    }

    private static function encodeHeader(string $value): string
    {
        return preg_match('/[^\x20-\x7E]/', $value) === 1
            ? '=?UTF-8?B?' . base64_encode($value) . '?='
            : $value;
    }

    private static function encodeName(string $value): string
    {
        return '"' . str_replace(['"', "\r", "\n"], '', $value) . '"';
    }

    /** The MIME source we are about to transmit (handy for deliverability checks). */
    public static function preview(string $to, string $subject, string $textBody, string $htmlBody = ''): string
    {
        $from = MAIL_FROM !== '' ? MAIL_FROM : ('no-reply@' . self::domain());
        return self::buildMime($to, $from, $subject, $textBody, $htmlBody, []);
    }

    /** The EHLO/Message-ID domain currently in use. */
    public static function identity(): string
    {
        return self::domain();
    }

    /** One line per outbound message, so it is always clear who received what. */
    private static function audit(string $to, string $subject, string $transport, bool $ok, ?string $error): void
    {
        storage_append('mail-sent.jsonl', [
            'at' => date('c'),
            'to' => $to,
            'subject' => $subject,
            'transport' => $transport,
            'ok' => $ok,
            'error' => $error,
        ]);
    }

    /**
     * Raw SMTP conversation (no extensions required beyond EHLO + AUTH LOGIN).
     *
     * @return array{ok:bool,error:?string}
     */
    private static function smtp(string $to, string $from, string $mime): array
    {
        $host = SMTP_HOST;
        $port = SMTP_PORT > 0 ? SMTP_PORT : 465;
        $secure = SMTP_SECURE;

        $target = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $context = stream_context_create(['ssl' => ['SNI_enabled' => true, 'peer_name' => $host]]);
        $socket = @stream_socket_client($target, $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $context);
        if ($socket === false) {
            return ['ok' => false, 'error' => 'connect: ' . $errstr];
        }
        stream_set_timeout($socket, 20);

        $expect = static function (array $codes) use ($socket): array {
            $lines = [];
            while (($line = fgets($socket, 515)) !== false) {
                $lines[] = rtrim($line, "\r\n");
                if (isset($line[3]) && $line[3] === ' ') {
                    break;
                }
            }
            $code = $lines !== [] ? (int) substr($lines[0], 0, 3) : 0;
            return ['code' => $code, 'ok' => in_array($code, $codes, true), 'lines' => $lines];
        };
        $write = static function (string $data) use ($socket): void {
            fwrite($socket, $data . "\r\n");
        };

        $greeting = $expect([220]);
        if (!$greeting['ok']) {
            fclose($socket);
            return ['ok' => false, 'error' => 'greeting: ' . ($greeting['lines'][0] ?? 'no response')];
        }

        $write('EHLO ' . self::domain());
        $ehlo = $expect([250]);
        if (!$ehlo['ok']) {
            fclose($socket);
            return ['ok' => false, 'error' => 'ehlo'];
        }

        if ($secure === 'tls') {
            $write('STARTTLS');
            $starttls = $expect([220]);
            if (!$starttls['ok'] || !@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                fclose($socket);
                return ['ok' => false, 'error' => 'starttls'];
            }
            $write('EHLO ' . self::domain());
            $expect([250]);
        }

        if (SMTP_USER !== '') {
            $write('AUTH LOGIN');
            if (!$expect([334])['ok']) {
                fclose($socket);
                return ['ok' => false, 'error' => 'auth-login'];
            }
            $write(base64_encode(SMTP_USER));
            if (!$expect([334])['ok']) {
                fclose($socket);
                return ['ok' => false, 'error' => 'auth-user'];
            }
            $write(base64_encode(SMTP_PASS));
            $auth = $expect([235]);
            if (!$auth['ok']) {
                fclose($socket);
                return ['ok' => false, 'error' => 'auth-pass: ' . ($auth['lines'][0] ?? '')];
            }
        }

        $write('MAIL FROM:<' . $from . '>');
        if (!$expect([250])['ok']) {
            fclose($socket);
            return ['ok' => false, 'error' => 'mail-from'];
        }
        $write('RCPT TO:<' . $to . '>');
        if (!$expect([250, 251])['ok']) {
            fclose($socket);
            return ['ok' => false, 'error' => 'rcpt'];
        }
        $write('DATA');
        if (!$expect([354])['ok']) {
            fclose($socket);
            return ['ok' => false, 'error' => 'data'];
        }

        // dot-stuffing + CRLF normalisation
        $payload = preg_replace('/(?m)^\./', '..', str_replace(["\r\n", "\r"], "\n", $mime));
        fwrite($socket, str_replace("\n", "\r\n", (string) $payload) . "\r\n.\r\n");
        $sent = $expect([250]);
        $write('QUIT');
        fclose($socket);

        return $sent['ok']
            ? ['ok' => true, 'error' => null]
            : ['ok' => false, 'error' => 'send: ' . ($sent['lines'][0] ?? '')];
    }
}