<?php
declare(strict_types=1);

/**
 * Claude Messages API over HTTPS (PHP's built-in cURL - no Composer, works on PHP 8.0 and newer).
 *
 * Every request:
 *  - model claude-opus-5-5, adaptive thinking (always on for this model), effort from Settings (low = fast replies)
 *  - server-side fallbacks "default": if a safety classifier declines a message, Anthropic re-runs it on the model
 *    it recommends for that case inside the same call (beta server-side-fallback-2026-07-01)
 *  - thinking.block_binding drop_block: the conversation is replayed verbatim, but if it ever changes (a new system
 *    prompt, a code update to the tools) the API drops the outdated thinking instead of failing (beta
 *    thinking-binding-controls-2026-08-01)
 *  - automatic prompt caching of tools + system + earlier turns
 *
 * Responses are decoded with json_decode(..., false) on purpose: objects stay objects ({} never turns into []),
 * so assistant turns can be sent back exactly as they came.
 *
 * The API key is read from the setting ai_api_key; it is never logged or shown.
 */
final class AiClient
{
    public const MODEL = 'claude-opus-5-5';
    public const API_URL = 'https://api.anthropic.com/v1/messages';
    public const API_VERSION = '2026-10-21';
    public const BETAS = ['server-side-fallback-2026-07-01', 'thinking-binding-controls-2026-08-01'];
    public const EFFORTS = ['low', 'medium', 'high'];

    public static function apiKey(): string
    {
        return trim((string) setting('ai_api_key', ''));
    }

    public static function configured(): bool
    {
        return self::apiKey() !== '' && function_exists('curl_init');
    }

    public static function effort(): string
    {
        $e = (string) setting('ai_effort', 'low');
        return in_array($e, self::EFFORTS, true) ? $e : 'low';
    }

    /**
     * One Messages API call. $system: string, $tools: tool definitions (snake_case wire format), $messages: the
     * conversation (arrays / stdClass objects, sent as they are).
     * @return object the decoded response (content, stop_reason, usage ...)
     * @throws AiException with a short, safe message (no key, no request body)
     */
    public static function create(string $system, array $tools, array $messages, int $maxTokens = 16000): object
    {
        $body = [
            'model'         => self::MODEL,
            'max_tokens'    => $maxTokens,
            'system'        => [['type' => 'text', 'text' => $system]],
            'messages'      => $messages,
            'thinking'      => ['type' => 'adaptive', 'block_binding' => ['prefix_mismatch_behavior' => 'drop_block']],
            'output_config' => ['effort' => self::effort()],
            'fallbacks'     => 'default',
            'cache_control' => ['type' => 'ephemeral'],
        ];
        if ($tools) {
            $body['tools'] = $tools;
        }
        return self::post($body);
    }

    private static function post(array $body): object
    {
        $key = self::apiKey();
        if ($key === '') {
            throw new AiException('AI is not set up (no API key).');
        }
        if (!function_exists('curl_init')) {
            throw new AiException('The PHP cURL extension is not enabled on this server.');
        }
        $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new AiException('Could not encode the request.');
        }
        $attempt = 0;
        while (true) {
            $attempt++;
            $ch = curl_init(self::API_URL);
            $headers = [];
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $json,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT        => 120,
                CURLOPT_HTTPHEADER     => [
                    'content-type: application/json',
                    'x-api-key: ' . $key,
                    'anthropic-version: ' . self::API_VERSION,
                    'anthropic-beta: ' . implode(',', self::BETAS),
                ],
                CURLOPT_HEADERFUNCTION => static function ($c, string $line) use (&$headers): int {
                    $p = strpos($line, ':');
                    if ($p !== false) {
                        $headers[strtolower(trim(substr($line, 0, $p)))] = trim(substr($line, $p + 1));
                    }
                    return strlen($line);
                },
            ]);
            $raw = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $netError = $raw === false ? curl_error($ch) : '';
            curl_close($ch);

            // retry: network trouble, rate limit (429), overloaded (529) and server errors - at most 2 retries
            $retryable = $raw === false || $code === 429 || $code === 529 || $code >= 500;
            if ($retryable && $attempt <= 2) {
                $wait = (int) ($headers['retry-after'] ?? 0);
                sleep(max(1, min(8, $wait ?: $attempt * 2)));
                continue;
            }
            if ($raw === false) {
                throw new AiException('Could not reach the AI service: ' . mb_substr($netError, 0, 120));
            }
            $res = json_decode((string) $raw, false);
            if ($code >= 200 && $code < 300 && is_object($res)) {
                return $res;
            }
            $type = is_object($res) && isset($res->error->type) ? (string) $res->error->type : 'http_' . $code;
            $msg = is_object($res) && isset($res->error->message) ? (string) $res->error->message : '';
            throw new AiException('AI service error (' . $type . ')' . ($msg !== '' ? ': ' . mb_substr($msg, 0, 160) : ''), $code);
        }
    }

    /** The reply text of a response (thinking blocks under the default display are empty and skipped). */
    public static function text(object $res): string
    {
        $out = [];
        foreach ((array) ($res->content ?? []) as $b) {
            if (is_object($b) && ($b->type ?? '') === 'text' && trim((string) ($b->text ?? '')) !== '') {
                $out[] = trim((string) $b->text);
            }
        }
        return trim(implode("\n\n", $out));
    }

    /** Input + output tokens of a response (cache reads / writes included in input). */
    public static function usage(object $res): array
    {
        $u = $res->usage ?? null;
        if (!is_object($u)) {
            return [0, 0];
        }
        $in = (int) ($u->input_tokens ?? 0) + (int) ($u->cache_creation_input_tokens ?? 0) + (int) ($u->cache_read_input_tokens ?? 0);
        return [$in, (int) ($u->output_tokens ?? 0)];
    }
}
