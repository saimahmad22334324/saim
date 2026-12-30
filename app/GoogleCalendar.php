<?php
declare(strict_types=1);

/**
 * Minimal Google Calendar client using a service account (no SDK, no composer).
 * Reads free/busy and inserts events on a calendar that is shared with the
 * service account e-mail address.
 */
final class GoogleCalendar
{
    private const TOKEN_CACHE = 'google-token.json';
    private const SCOPE = 'https://www.googleapis.com/auth/calendar';

    private string $calendarId;
    /** @var array<string,mixed> */
    private array $sa;

    public function __construct(?string $credentialsPath = null, ?string $calendarId = null)
    {
        $this->calendarId = (string) ($calendarId ?? GOOGLE_CALENDAR_ID);
        $raw = trim((string) ($credentialsPath ?? GOOGLE_SA_JSON));
        $json = [];
        if ($raw !== '') {
            if (is_file($raw)) {
                $decoded = json_decode((string) file_get_contents($raw), true);
            } elseif (is_file(BASE_PATH . '/' . ltrim($raw, '/\\'))) {
                $decoded = json_decode((string) file_get_contents(BASE_PATH . '/' . ltrim($raw, '/\\')), true);
            } elseif ($raw[0] === '{') {
                $decoded = json_decode($raw, true);
            } else {
                $b64 = base64_decode($raw, true);
                $decoded = is_string($b64) ? json_decode($b64, true) : null;
            }
            if (is_array($decoded)) {
                $json = $decoded;
            }
        }
        $this->sa = $json;
    }

    public function isConfigured(): bool
    {
        return $this->calendarId !== ''
            && isset($this->sa['client_email'], $this->sa['private_key'])
            && is_string($this->sa['private_key'])
            && $this->sa['private_key'] !== '';
    }

    /** @return array<int,array{start:string,end:string}> busy intervals (RFC3339) */
    public function busy(string $timeMin, string $timeMax): array
    {
        $token = $this->accessToken();
        if ($token === null) {
            storage_append('booking-errors.jsonl', [
                'at' => date('c'),
                'where' => 'google.busy',
                'error' => $this->isConfigured() ? 'no_access_token' : 'not_configured',
                'note' => 'Availability fell back to clinic hours for this request.',
            ]);
            return [];
        }
        $body = json_encode([
            'timeMin' => $timeMin,
            'timeMax' => $timeMax,
            'timeZone' => 'UTC',
            'items' => [['id' => $this->calendarId]],
        ], JSON_UNESCAPED_SLASHES);

        $res = $this->post('https://www.googleapis.com/calendar/v3/freeBusy', (string) $body, $token);
        if (!is_array($res) || !isset($res['calendars'][$this->calendarId]['busy'])) {
            /* A calendar the service account cannot see answers with an `errors` entry -
               never treat that as "no busy times", or we would double-book. */
            $entry = is_array($res) ? ($res['calendars'][$this->calendarId] ?? []) : [];
            storage_append('booking-errors.jsonl', [
                'at' => date('c'),
                'where' => 'google.freebusy',
                'calendar' => $this->calendarId,
                'error' => (string) ($entry['errors'][0]['reason'] ?? 'no_busy_data'),
                'note' => 'Calendar not readable - availability fell back to clinic hours for this request.',
            ]);
            return [];
        }
        $out = [];
        foreach ($res['calendars'][$this->calendarId]['busy'] as $slot) {
            if (isset($slot['start'], $slot['end'])) {
                $out[] = ['start' => (string) $slot['start'], 'end' => (string) $slot['end']];
            }
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $event
     * @return array{ok:bool,id:?string,error:?string}
     */
    public function insertEvent(array $event): array
    {
        $token = $this->accessToken();
        if ($token === null) {
            return ['ok' => false, 'id' => null, 'error' => 'no_access_token'];
        }
        $url = 'https://www.googleapis.com/calendar/v3/calendars/' . rawurlencode($this->calendarId) . '/events';
        $res = $this->post(
            $url,
            (string) json_encode($event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            $token
        );
        if (!is_array($res) || !isset($res['id'])) {
            $error = is_array($res) && isset($res['error']['message'])
                ? (string) $res['error']['message'] : 'event_failed';
            return ['ok' => false, 'id' => null, 'error' => $error];
        }
        return ['ok' => true, 'id' => (string) $res['id'], 'error' => null];
    }

    /**
     * List this calendar's events (used by diagnostics - the booking flow only needs freeBusy).
     *
     * @return array<int,array<string,mixed>>
     */
    public function listEvents(string $timeMin, string $timeMax, int $max = 50): array
    {
        $token = $this->accessToken();
        if ($token === null) {
            return [];
        }
        $url = 'https://www.googleapis.com/calendar/v3/calendars/' . rawurlencode($this->calendarId)
            . '/events?' . http_build_query([
                'timeMin' => $timeMin,
                'timeMax' => $timeMax,
                'singleEvents' => 'true',
                'orderBy' => 'startTime',
                'maxResults' => $max,
            ]);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token],
        ]);
        $ca = $this->caBundle();
        if ($ca !== null) {
            curl_setopt($ch, CURLOPT_CAINFO, $ca);
        }
        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $json = json_decode($raw, true);
        return ($status === 200 && is_array($json) && isset($json['items'])) ? $json['items'] : [];
    }

    /** Remove an event (used when an appointment is cancelled). */
    public function deleteEvent(string $eventId): bool
    {
        $token = $this->accessToken();
        if ($token === null) {
            return false;
        }
        $url = 'https://www.googleapis.com/calendar/v3/calendars/'
            . rawurlencode($this->calendarId) . '/events/' . rawurlencode($eventId);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => 'DELETE',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token],
        ]);
        $ca = $this->caBundle();
        if ($ca !== null) {
            curl_setopt($ch, CURLOPT_CAINFO, $ca);
        }
        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return $status === 200 || $status === 204 || $status === 410;
    }

    /**
     * Lightweight health probe: can this service account actually reach the calendar?
     * Cached for 10 minutes so the admin page can show the real state cheaply.
     *
     * @return array{ok:bool,detail:string,role:string,checked:int}
     */
    public function probe(): array
    {
        $cache = BASE_PATH . '/storage/google-probe.json';
        if (is_file($cache)) {
            $cached = json_decode((string) @file_get_contents($cache), true);
            if (is_array($cached) && (int) ($cached['checked'] ?? 0) > time() - 600) {
                return $cached;
            }
        }

        $result = ['ok' => false, 'detail' => 'not configured', 'role' => '', 'checked' => time()];
        if ($this->isConfigured()) {
            $token = $this->accessToken();
            if ($token === null) {
                $result['detail'] = 'could not obtain a Google access token - re-download the service-account key';
            } else {
                /* The share list is the reliable signal: reading it needs writer/owner,
                   and it tells us our exact role. (accessRole on the calendar itself is
                   omitted for service accounts.) */
                $url = 'https://www.googleapis.com/calendar/v3/calendars/'
                    . rawurlencode($this->calendarId) . '/acl';
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT => 20,
                    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token],
                ]);
                $ca = $this->caBundle();
                if ($ca !== null) {
                    curl_setopt($ch, CURLOPT_CAINFO, $ca);
                }
                $raw = (string) curl_exec($ch);
                $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                curl_close($ch);
                $json = json_decode($raw, true);

                if ($status === 200 && is_array($json)) {
                    $mine = '';
                    $owner = '';
                    foreach (($json['items'] ?? []) as $item) {
                        $value = (string) ($item['scope']['value'] ?? '');
                        $role = (string) ($item['role'] ?? '');
                        if ($role === 'owner') {
                            $owner = $value !== '' ? $value : 'owner';
                        }
                        if ($value !== '' && ($this->sa['client_email'] ?? '') === $value) {
                            $mine = $role;
                        }
                    }
                    $nicer = [
                        'owner' => 'owner (full control)',
                        'writer' => 'writer (make changes, sees event details)',
                        'writerWithoutPrivateAccess' => 'writer (make changes, private events shown as busy)',
                        'reader' => 'reader only',
                        'freeBusyReader' => 'free/busy only',
                    ][$mine] ?? $mine;

                    if ($mine === '') {
                        $result['detail'] = 'the service account is not on this calendar\'s share list '
                            . 'as an editor (owner is ' . ($owner ?: 'unknown') . ')';
                    } else {
                        $result['role'] = $mine;
                        $result['ok'] = in_array($mine, ['owner', 'writer', 'writerWithoutPrivateAccess'], true);
                        $result['detail'] = $result['ok']
                            ? 'connected as ' . $nicer . ' - events will be created'
                            : 'shared as ' . $nicer . ' - change the permission to "Make changes to events"';
                    }
                } elseif ($status === 403) {
                    $result['role'] = 'reader';
                    $result['detail'] = 'read-only access - change the sharing permission to "Make changes to events"';
                } elseif ($status === 404) {
                    $result['detail'] = 'the service account is not on this calendar\'s share list yet';
                } else {
                    $result['detail'] = 'Google replied HTTP ' . $status;
                }
            }
        }

        @file_put_contents($cache, json_encode($result));
        return $result;
    }

    /* ------------------------------------------------------------------ */

    private function accessToken(): ?string
    {
        if (!$this->isConfigured()) {
            return null;
        }
        $cached = $this->cachedToken();
        if ($cached !== null) {
            return $cached;
        }

        $now = time();
        $aud = (string) ($this->sa['token_uri'] ?? 'https://oauth2.googleapis.com/token');
        $jwt = $this->signJwt([
            'iss' => (string) $this->sa['client_email'],
            'scope' => self::SCOPE,
            'aud' => $aud,
            'iat' => $now,
            'exp' => $now + 3600,
        ]);
        if ($jwt === null) {
            return null;
        }

        $ch = curl_init($aud);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $ca = $this->caBundle();
        if ($ca !== null) {
            curl_setopt($ch, CURLOPT_CAINFO, $ca);
        }
        $raw = curl_exec($ch);
        curl_close($ch);
        if (!is_string($raw)) {
            return null;
        }
        $json = json_decode($raw, true);
        if (!is_array($json) || !isset($json['access_token'])) {
            storage_append('booking-errors.jsonl', [
                'at' => date('c'),
                'where' => 'google.token',
                'body' => substr($raw, 0, 400),
            ]);
            return null;
        }
        $expires = time() + max(60, ((int) ($json['expires_in'] ?? 3600)) - 120);
        @file_put_contents(
            BASE_PATH . '/storage/' . self::TOKEN_CACHE,
            json_encode(['token' => (string) $json['access_token'], 'expires' => $expires])
        );
        return (string) $json['access_token'];
    }

    private function cachedToken(): ?string
    {
        $file = BASE_PATH . '/storage/' . self::TOKEN_CACHE;
        if (!is_file($file)) {
            return null;
        }
        $json = json_decode((string) @file_get_contents($file), true);
        if (!is_array($json) || empty($json['token']) || empty($json['expires'])) {
            return null;
        }
        return ((int) $json['expires'] > time()) ? (string) $json['token'] : null;
    }

    /** @param array<string,mixed> $claims */
    private function signJwt(array $claims): ?string
    {
        $segments = [
            $this->base64url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
            $this->base64url((string) json_encode($claims)),
        ];
        $input = implode('.', $segments);
        $key = openssl_pkey_get_private((string) $this->sa['private_key']);
        if ($key === false) {
            storage_append('booking-errors.jsonl', [
                'at' => date('c'),
                'where' => 'google.jwt',
                'error' => 'private_key_unreadable',
                'note' => 'The service-account key is present but cannot be read - re-download it.',
            ]);
            return null;
        }
        $signature = '';
        if (!openssl_sign($input, $signature, $key, OPENSSL_ALGO_SHA256)) {
            return null;
        }
        $segments[] = $this->base64url($signature);
        return implode('.', $segments);
    }

    private function base64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /** @return array<string,mixed>|null */
    private function post(string $url, string $body, string $token): ?array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Content-Type: application/json',
            ],
        ]);
        $ca = $this->caBundle();
        if ($ca !== null) {
            curl_setopt($ch, CURLOPT_CAINFO, $ca);
        }
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (!is_string($raw)) {
            return null;
        }
        $json = json_decode($raw, true);
        if ($status >= 400) {
            storage_append('booking-errors.jsonl', [
                'at' => date('c'),
                'where' => 'google.post',
                'status' => $status,
                'body' => substr($raw, 0, 400),
            ]);
        }
        return is_array($json) ? $json : null;
    }

    private function caBundle(): ?string
    {
        $candidates = [
            (string) (Env::get('CA_BUNDLE') ?? ''),
            BASE_PATH . '/runtime/php/extras/ssl/cacert.pem',
        ];
        foreach ($candidates as $path) {
            if ($path !== '' && is_file($path)) {
                return $path;
            }
        }
        return null;
    }
}