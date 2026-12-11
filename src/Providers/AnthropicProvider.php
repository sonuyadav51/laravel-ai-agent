<?php

namespace SonuYadav\AiAgent\Providers;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use SonuYadav\AiAgent\Contracts\Provider;
use SonuYadav\AiAgent\Support\ProviderResponse;

/** Claude through the Anthropic Messages API. */
final class AnthropicProvider implements Provider
{
    public function __construct(private readonly array $config, private readonly int $timeout = 60) {}

    public function chat(string $system, array $messages, array $tools, int $maxTokens): ProviderResponse
    {
        if (empty($this->config['api_key'])) throw new RuntimeException('Set ANTHROPIC_API_KEY to use the anthropic provider.');

        $body = [
            'model' => $this->config['model'],
            'max_tokens' => $maxTokens,
            // The system prompt and tool list are stable, so they are marked for prompt caching.
            'system' => [['type' => 'text', 'text' => $system, 'cache_control' => ['type' => 'ephemeral']]],
            'messages' => $this->toAnthropic($messages),
        ];
        if ($tools) {
            $body['tools'] = $tools;
        }

        $res = Http::withHeaders([
            'x-api-key' => $this->config['api_key'],
            'anthropic-version' => $this->config['version'] ?? '2023-06-01',
        ])->timeout($this->timeout)->retry(2, 1000, throw: false)->post(rtrim($this->config['base_url'], '/').'/messages', $body);

        if ($res->failed()) {
            throw new RuntimeException('Anthropic API error '.$res->status().': '.mb_substr((string) $res->json('error.message', $res->body()), 0, 300));
        }

        $text = '';
        $calls = [];
        foreach ($res->json('content', []) as $block) {
            if (($block['type'] ?? '') === 'text') $text .= $block['text'];
            if (($block['type'] ?? '') === 'tool_use') $calls[] = ['id' => $block['id'], 'name' => $block['name'], 'input' => (array) ($block['input'] ?? [])];
        }
        $stop = match ($res->json('stop_reason')) {
            'end_turn', 'stop_sequence' => 'end',
            'tool_use' => 'tool_calls',
            'max_tokens' => 'max_tokens',
            default => 'other',
        };

        return new ProviderResponse(
            $text,
            $calls,
            $stop,
            (int) $res->json('usage.input_tokens', 0) + (int) $res->json('usage.cache_read_input_tokens', 0) + (int) $res->json('usage.cache_creation_input_tokens', 0),
            (int) $res->json('usage.output_tokens', 0),
        );
    }

    private function toAnthropic(array $messages): array
    {
        return array_map(function (array $m) {
            return match ($m['role']) {
                'user' => ['role' => 'user', 'content' => $m['content']],
                'assistant' => ['role' => 'assistant', 'content' => array_values(array_filter([
                    ($m['text'] ?? '') !== '' ? ['type' => 'text', 'text' => $m['text']] : null,
                    ...array_map(fn ($c) => ['type' => 'tool_use', 'id' => $c['id'], 'name' => $c['name'], 'input' => (object) $c['input']], $m['tool_calls'] ?? []),
                ]))],
                'tool' => ['role' => 'user', 'content' => array_map(fn ($r) => [
                    'type' => 'tool_result', 'tool_use_id' => $r['id'], 'content' => $r['content'], 'is_error' => (bool) $r['is_error'],
                ], $m['results'])],
            };
        }, $messages);
    }
}
