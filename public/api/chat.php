<?php
declare(strict_types=1);

/**
 * POST /api/chat.php  ->  text/event-stream
 * Body: {"messages":[{"role":"user","content":"..."}], "session":"..."}
 *
 * Events: meta | delta | done | error
 * The Groq key stays on the server; the browser only ever sees text deltas.
 */
require __DIR__ . '/../../app/bootstrap.php';

header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache, no-store, no-transform');
header('X-Accel-Buffering: no');
header('Connection: keep-alive');
@ini_set('zlib.output_compression', '0');
while (ob_get_level() > 0) {
    @ob_end_flush();
}
@ob_implicit_flush(true);

/** @param array<string,mixed> $data */
function sse(string $event, array $data): void
{
    echo 'event: ' . $event . "\n";
    echo 'data: ' . json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n\n";
    flush();
}

function fail(string $message, string $code = 'error', int $status = 200): never
{
    if (!headers_sent()) {
        http_response_code($status);
    }
    sse('error', [
        'code' => $code,
        'message' => $message,
        'fallback' => Knowledge::fallback(),
        'phones' => Content::PHONES,
    ]);
    sse('done', ['ok' => false]);
    exit;
}

/**
 * The offline assistant: answers from the clinic's own content and runs the
 * appointment flow with no API, no key and no internet.
 *
 * @param array<int,array{role:string,content:string}> $history
 */
function emitLocal(array $history, string $engine = 'local'): void
{
    $local = LocalBrain::respond($history);

    if (!empty($local['slots'])) {
        sse('slots', [
            'timezone' => BOOKING_TZ,
            'source' => Booking::mode(),
            'times' => array_slice($local['slots'], 0, 6),
        ]);
    }
    if (!empty($local['booked'])) {
        sse('booked', $local['booked']);
    }

    $text = trim((string) ($local['text'] ?? ''));
    if ($text === '') {
        $text = Knowledge::fallback();
    }
    foreach (str_split($text, 160) as $piece) {
        sse('delta', ['text' => $piece]);
    }

    storage_append('chat-usage.jsonl', [
        'at' => date('c'),
        'model' => 'local-brain',
        'prompt_tokens' => 0,
        'cached_tokens' => 0,
        'completion_tokens' => 0,
        'est_cost_usd' => 0,
        'booked' => !empty($local['booked']),
    ]);
    sse('done', ['ok' => true, 'engine' => $engine, 'usage' => ['prompt_tokens' => 0, 'completion_tokens' => 0]]);
    exit;
}

if (!is_post()) {
    fail('Use POST for this endpoint.', 'method_not_allowed', 405);
}

if (!CHAT_ENABLED) {
    fail('The assistant is switched off right now.', 'disabled');
}

$raw = file_get_contents('php://input') ?: '';
$raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw; /* tolerate byte-order marks */
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    fail('Malformed request.', 'bad_request', 400);
}

/* ---- rate limiting (per IP, in addition to per session) ------------------ */
$limit = new RateLimit();
$ipGate = $limit->hit('chat:' . client_ip(), 40, 600);
if (!$ipGate['allowed']) {
    fail('Too many messages from this connection. Please wait a moment.', 'rate_limited', 429);
}

/* ---- message validation -------------------------------------------------- */
$incoming = $payload['messages'] ?? null;
if (!is_array($incoming) || $incoming === []) {
    fail('No message received.', 'empty', 400);
}

$history = [];
foreach ($incoming as $item) {
    if (!is_array($item)) {
        continue;
    }
    $role = $item['role'] ?? '';
    $content = clean_text((string) ($item['content'] ?? ''), 2000);
    if (!in_array($role, ['user', 'assistant'], true) || $content === '') {
        continue;
    }
    $history[] = ['role' => $role, 'content' => $content];
}
if ($history === [] || end($history)['role'] !== 'user') {
    fail('Please send a question for the assistant.', 'empty', 400);
}

/* keep the context small: system + last 8 turns (fewer tokens = fewer rate limits) */
$history = array_slice($history, -8);

/* Which brain answers? local = no API needed at all. */
$engine = (CHAT_MODE === 'local' || !(new Groq())->isConfigured()) ? 'local' : 'groq';

$messages = array_merge(
    [['role' => 'system', 'content' => Knowledge::systemPrompt()]],
    $history
);

sse('meta', [
    'model' => $engine === 'local' ? 'offline assistant' : CHAT_MODEL,
    'engine' => $engine,
    'suggestions' => Knowledge::quickReplies(),
    'booking' => Booking::isEnabled(),
]);

if ($engine === 'local') {
    emitLocal($history);   /* exits */
}

$tools = Booking::isEnabled() ? BookingTools::definitions() : [];
$emittedText = '';
$onDelta = static function (string $delta) use (&$emittedText): void {
    $emittedText .= $delta;
    sse('delta', ['text' => $delta]);
};

$client = new Groq();
$result = ['ok' => false, 'error' => 'not_started', 'text' => '', 'tool_calls' => []];
$usedFallbackModel = false;
$booked = null;
$slotsShown = false;
$usageTotal = ['prompt_tokens' => 0, 'completion_tokens' => 0, 'cached_tokens' => 0];

/* up to 3 rounds: model -> tool -> model ... */
for ($round = 0; $round < 3; $round++) {
    /* one automatic retry when Groq's tokens-per-minute limit is hit */
    $attempt = 0;
    do {
        $result = $client->stream($messages, $onDelta, 0.6, 700, $tools);
        $rateLimited = !$result['ok'] && $result['text'] === ''
            && preg_match('/rate limit|tokens per minute|429/i', (string) $result['error']) === 1;
        if ($rateLimited && $attempt < 1) {
            $attempt++;
            sleep(3);
            continue;
        }
        break;
    } while (true);

    /* If the primary model was retired for this account, retry once with the fallback. */
    if (!$result['ok'] && $result['text'] === '' && $tools !== []) {
        $result = $client->stream($messages, $onDelta, 0.6, 700, []);
    }
    $modelIssue = !$result['ok'] && $result['text'] === ''
        && (bool) preg_match('/does not exist|decommission|not found|no access|model_not_found/i', (string) $result['error']);
    if ($modelIssue && CHAT_MODEL_FALLBACK !== '' && CHAT_MODEL_FALLBACK !== CHAT_MODEL && !$usedFallbackModel) {
        $usedFallbackModel = true;
        $client = new Groq(null, CHAT_MODEL_FALLBACK);
        storage_append('chat-errors.jsonl', [
            'at' => date('c'),
            'note' => 'fell back to ' . CHAT_MODEL_FALLBACK,
            'primary' => CHAT_MODEL,
        ]);
        $result = $client->stream($messages, $onDelta, 0.6, 700, $tools);
    }

    $calls = $result['tool_calls'] ?? [];
    $roundUsage = is_array($result['usage'] ?? null) ? $result['usage'] : [];
    foreach (['prompt_tokens', 'completion_tokens', 'cached_tokens'] as $field) {
        $usageTotal[$field] += (int) ($roundUsage[$field] ?? 0);
    }
    if (APP_DEBUG) {
        storage_append('chat-debug.jsonl', [
            'at' => date('c'),
            'round' => $round,
            'ok' => (bool) $result['ok'],
            'finish' => $result['finish'] ?? '',
            'text_len' => strlen((string) $result['text']),
            'tools' => array_map(static fn (array $c): string => $c['function']['name'], $calls),
            'error' => $result['error'] ?? null,
        ]);
    }
    if (!$result['ok'] || $calls === []) {
        break;
    }

    /* record the assistant turn that requested the tools */
    $messages[] = [
        'role' => 'assistant',
        'content' => $result['text'] !== '' ? $result['text'] : null,
        'tool_calls' => array_map(static function (array $call, int $i): array {
            return [
                'id' => $call['id'] !== '' ? $call['id'] : ('call_' . $i),
                'type' => 'function',
                'function' => [
                    'name' => $call['function']['name'],
                    'arguments' => $call['function']['arguments'] !== '' ? $call['function']['arguments'] : '{}',
                ],
            ];
        }, $calls, array_keys($calls)),
    ];

    foreach ($calls as $i => $call) {
        $name = $call['function']['name'];
        $args = json_decode($call['function']['arguments'] ?: '{}', true);
        $args = is_array($args) ? $args : [];
        $payload = BookingTools::run($name, $args);

        /* show the visitor the free slots the diary actually returned */
        if ($name === 'check_availability' && !empty($payload['slots'])) {
            $slotsShown = true;
            sse('slots', [
                'timezone' => $payload['timezone'] ?? BOOKING_TZ,
                'source' => $payload['source'] ?? 'clinic_hours',
                'times' => array_slice($payload['slots'], 0, 6),
            ]);
        }
        if ($name === 'book_appointment' && !empty($payload['ok'])) {
            $booked = $payload;
            sse('booked', [
                'reference' => $payload['reference'],
                'when' => $payload['when'],
                'email' => $payload['email'],
                'email_sent' => (bool) $payload['email_sent'],
                'calendar' => $payload['calendar'],
            ]);
        }

        $messages[] = [
            'role' => 'tool',
            'tool_call_id' => $call['id'] !== '' ? $call['id'] : ('call_' . $i),
            'content' => (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ];
    }
}

if (!$result['ok'] && $result['text'] === '' && $emittedText === '') {
    storage_append('chat-errors.jsonl', [
        'at' => date('c'),
        'ip' => client_ip(),
        'error' => $result['error'],
        'note' => 'AI unavailable - the offline assistant answered instead.',
    ]);
    emitLocal($history, 'local-fallback');   /* exits - the chat never breaks */
}

/* Safety net: a tool-only round must never leave the visitor with an empty bubble. */
if (trim($emittedText) === '') {
    $phones = implode(' / ', Content::PHONES);
    if (is_array($booked)) {
        sse('delta', ['text' => 'Done - your appointment is confirmed for ' . $booked['when']
            . ' (reference ' . $booked['reference'] . '). '
            . ($booked['email_sent']
                ? 'A confirmation e-mail with a calendar invite is on its way to ' . $booked['email'] . '.'
                : 'The team will confirm by phone on ' . $phones . '.')]);
    } elseif ($slotsShown) {
        sse('delta', ['text' => 'These are the free times I can see. Tell me which one suits you and '
            . 'I will hold it for you.']);
    } else {
        sse('delta', ['text' => 'Sorry, I had a hiccup on that one - could you send it again? '
            . 'If it keeps happening, please call ' . $phones . '.']);
    }
}

/* Cost & usage audit - also the number we quote to the clinic for API budgeting. */
$inRate = CHAT_MODEL === 'openai/gpt-oss-20b' ? 0.17 : 0.33;    // $ per 1M input tokens
$outRate = CHAT_MODEL === 'openai/gpt-oss-20b' ? 0.36 : 0.71;    // $ per 1M output tokens
$billableIn = max(0, $usageTotal['prompt_tokens'] - $usageTotal['cached_tokens']);
$cost = ($billableIn / 1000000) * $inRate
    + ($usageTotal['cached_tokens'] / 1000000) * ($inRate * 0.5)     // cache hit = 50% off
    + ($usageTotal['completion_tokens'] / 1000000) * $outRate;

if ($usageTotal['prompt_tokens'] + $usageTotal['completion_tokens'] > 0) {
    storage_append('chat-usage.jsonl', [
        'at' => date('c'),
        'model' => CHAT_MODEL,
        'prompt_tokens' => $usageTotal['prompt_tokens'],
        'cached_tokens' => $usageTotal['cached_tokens'],
        'completion_tokens' => $usageTotal['completion_tokens'],
        'est_cost_usd' => round($cost, 6),
        'booked' => is_array($booked),
    ]);
}

sse('done', ['ok' => true, 'usage' => $usageTotal, 'cost_usd' => round($cost, 6)]);
exit;