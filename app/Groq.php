<?php
declare(strict_types=1);

/**
 * Tiny streaming client for the Groq chat completions API (OpenAI-compatible).
 * The API key never reaches the browser: only this server-side class sees it.
 */
final class Groq
{
    private string $apiKey;
    private string $model;
    private string $endpoint;

    public function __construct(?string $apiKey = null, ?string $model = null, ?string $endpoint = null)
    {
        $this->apiKey = (string) ($apiKey ?? GROQ_API_KEY);
        $this->model = (string) ($model ?? CHAT_MODEL);
        $this->endpoint = (string) ($endpoint ?? 'https://api.groq.com/openai/v1/chat/completions');
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '' && strlen($this->apiKey) > 20;
    }

    /**
     * Streams the completion, calling $onDelta($text) for every token chunk.
     *
     * @param array<int,array<string,mixed>> $messages
     * @param array<int,array<string,mixed>> $tools OpenAI-style function tools
     * @return array{ok:bool,error:?string,text:string,tool_calls:array<int,array<string,mixed>>}
     */
    public function stream(
        array $messages,
        callable $onDelta,
        float $temperature = 0.6,
        int $maxTokens = 700,
        array $tools = []
    ): array {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'error' => 'missing_api_key', 'text' => '', 'tool_calls' => []];
        }

        $payload = [
            'model' => $this->model,
            'messages' => array_values($messages),
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
            'top_p' => 0.9,
            'stream' => true,
            'stream_options' => ['include_usage' => true],
        ];
        if ($tools !== []) {
            $payload['tools'] = array_values($tools);
            $payload['tool_choice'] = 'auto';
        }

        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($body === false) {
            return ['ok' => false, 'error' => 'encode_failed', 'text' => '', 'tool_calls' => []];
        }
        $headers = [
            'Content-Type: application/json',
            'Accept: text/event-stream',
            'Authorization: Bearer ' . $this->apiKey,
        ];

        if (!function_exists('curl_init')) {
            return $this->streamWithStreams($body, $headers, $onDelta);
        }

        $buffer = '';
        $raw = '';
        $text = '';
        $toolCalls = [];
        $status = 0;
        $finishReason = '';
        $usage = [];

        $ch = curl_init($this->endpoint);
        $options = [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_TIMEOUT => 90,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $header) use (&$status): int {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $m) === 1) {
                    $status = (int) $m[1];
                }
                return strlen($header);
            },
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$buffer, &$raw, &$text, &$toolCalls, &$finishReason, &$usage, $onDelta): int {
                $buffer .= $chunk;
                while (($pos = strpos($buffer, "\n")) !== false) {
                    $line = trim(substr($buffer, 0, $pos));
                    $buffer = substr($buffer, $pos + 1);
                    if ($line === '') {
                        continue;
                    }
                    if (!str_starts_with($line, 'data:')) {
                        $raw .= $line . "\n";
                        continue;
                    }
                    $data = trim(substr($line, 5));
                    if ($data === '[DONE]') {
                        continue;
                    }
                    $json = json_decode($data, true);
                    if (!is_array($json)) {
                        continue;
                    }
                    $delta = $json['choices'][0]['delta'] ?? [];
                    $finish = $json['choices'][0]['finish_reason'] ?? null;
                    if (is_string($finish) && $finish !== '') {
                        $finishReason = $finish;
                    }
                    /* token accounting: OpenAI-compatible `usage` or Groq's `x_groq.usage` */
                    $usageBlock = $json['usage'] ?? ($json['x_groq']['usage'] ?? null);
                    if (is_array($usageBlock)) {
                        foreach (['prompt_tokens', 'completion_tokens', 'total_tokens'] as $field) {
                            if (isset($usageBlock[$field])) {
                                $usage[$field] = (int) $usageBlock[$field];
                            }
                        }
                        if (isset($usageBlock['prompt_tokens_details']['cached_tokens'])) {
                            $usage['cached_tokens'] = (int) $usageBlock['prompt_tokens_details']['cached_tokens'];
                        }
                    }
                    $content = $delta['content'] ?? null;
                    if (is_string($content) && $content !== '') {
                        $text .= $content;
                        $onDelta($content);
                    }
                    $calls = $delta['tool_calls'] ?? null;
                    if (is_array($calls)) {
                        foreach ($calls as $call) {
                            $index = (int) ($call['index'] ?? 0);
                            if (!isset($toolCalls[$index])) {
                                $toolCalls[$index] = [
                                    'id' => '',
                                    'type' => 'function',
                                    'function' => ['name' => '', 'arguments' => ''],
                                ];
                            }
                            if (isset($call['id']) && is_string($call['id'])) {
                                $toolCalls[$index]['id'] = $call['id'];
                            }
                            if (isset($call['function']['name']) && is_string($call['function']['name'])) {
                                $toolCalls[$index]['function']['name'] .= $call['function']['name'];
                            }
                            if (isset($call['function']['arguments']) && is_string($call['function']['arguments'])) {
                                $toolCalls[$index]['function']['arguments'] .= $call['function']['arguments'];
                            }
                        }
                    }
                }
                return strlen($chunk);
            },
        ];

        $caBundle = $this->caBundle();
        if ($caBundle !== null) {
            $options[CURLOPT_CAINFO] = $caBundle;
        }
        curl_setopt_array($ch, $options);

        curl_exec($ch);
        $curlError = curl_errno($ch) !== 0 ? curl_error($ch) : null;
        curl_close($ch);

        $calls = array_values(array_filter($toolCalls, static fn (array $c): bool => $c['function']['name'] !== ''));

        if ($status >= 400) {
            $message = 'api_error';
            $decoded = json_decode(trim($raw), true);
            if (is_array($decoded) && isset($decoded['error']['message'])) {
                $message = (string) $decoded['error']['message'];
            }
            return ['ok' => false, 'error' => $message, 'text' => $text, 'tool_calls' => []];
        }
        if ($curlError !== null && $text === '' && $calls === []) {
            return ['ok' => false, 'error' => $curlError, 'text' => '', 'tool_calls' => [], 'finish' => $finishReason];
        }
        return [
            'ok' => true,
            'error' => null,
            'text' => $text,
            'tool_calls' => $calls,
            'finish' => $finishReason,
            'usage' => $usage,
        ];
    }

    /**
     * Optional CA bundle: CA_BUNDLE from .env, or the cert shipped with the bundled runtime.
     */
    private function caBundle(): ?string
    {
        $configured = (string) (Env::get('CA_BUNDLE') ?? '');
        $candidates = [
            $configured,
            BASE_PATH . '/runtime/php/extras/ssl/cacert.pem',
        ];
        foreach ($candidates as $path) {
            if ($path !== '' && is_file($path)) {
                return $path;
            }
        }
        return null;
    }

    /**
     * Fallback for hosts without cURL: same API, no incremental streaming.
     *
     * @param array<int,string> $headers
     * @return array{ok:bool,error:?string,text:string}
     */
    private function streamWithStreams(string $body, array $headers, callable $onDelta): array
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headers),
                'content' => $body,
                'timeout' => 90,
                'ignore_errors' => true,
            ],
        ]);
        $response = @file_get_contents($this->endpoint, false, $context);
        if ($response === false) {
            return ['ok' => false, 'error' => 'network_error', 'text' => '', 'tool_calls' => []];
        }
        $text = '';
        foreach (explode("\n", $response) as $line) {
            $line = trim($line);
            if (!str_starts_with($line, 'data:')) {
                continue;
            }
            $data = trim(substr($line, 5));
            if ($data === '' || $data === '[DONE]') {
                continue;
            }
            $json = json_decode($data, true);
            $delta = is_array($json) ? ($json['choices'][0]['delta']['content'] ?? null) : null;
            if (is_string($delta) && $delta !== '') {
                $text .= $delta;
                $onDelta($delta);
            }
        }
        return $text === ''
            ? ['ok' => false, 'error' => 'empty_response', 'text' => '', 'tool_calls' => []]
            : ['ok' => true, 'error' => null, 'text' => $text, 'tool_calls' => []];
    }
}