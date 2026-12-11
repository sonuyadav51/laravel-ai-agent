<?php

namespace SonuYadav\AiAgent\Providers;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use SonuYadav\AiAgent\Contracts\Provider;
use SonuYadav\AiAgent\Support\ProviderResponse;

/** OpenAI (or any compatible API) through Chat Completions with function tools. */
final class OpenAiProvider implements Provider
{
    public function __construct(private readonly array $config, private readonly int $timeout = 60) {}

    public function chat(string $system, array $messages, array $tools, int $maxTokens): ProviderResponse
    {
        if (empty($this->config['api_key'])) throw new RuntimeException('Set OPENAI_API_KEY to use the openai provider.');

        $body = [
            'model' => $this->config['model'],
            'max_completion_tokens' => $maxTokens,
            'messages' => [['role' => 'system', 'content' => $system], ...$this->toOpenAi($messages)],
        ];
        if ($tools) {
            $body['tools'] = array_map(fn ($t) => ['type' => 'function', 'function' => [
                'name' => $t['name'], 'description' => $t['description'], 'parameters' => $t['input_schema'],
            ]], $tools);
        }

        $res = Http::withToken($this->config['api_key'])->timeout($this->timeout)->retry(2, 1000, throw: false)
            ->post(rtrim($this->config['base_url'], '/').'/chat/completions', $body);

        if ($res->failed()) {
            throw new RuntimeException('OpenAI API error '.$res->status().': '.mb_substr((string) $res->json('error.message', $res->body()), 0, 300));
        }

        $msg = $res->json('choices.0.message', []);
        $calls = array_map(fn ($c) => [
            'id' => $c['id'],
            'name' => $c['function']['name'],
            'input' => (array) (json_decode($c['function']['arguments'] ?? '{}', true) ?? []),
        ], $msg['tool_calls'] ?? []);
        $stop = match ($res->json('choices.0.finish_reason')) {
            'stop' => 'end',
            'tool_calls' => 'tool_calls',
            'length' => 'max_tokens',
            default => 'other',
        };

        return new ProviderResponse((string) ($msg['content'] ?? ''), $calls, $stop, (int) $res->json('usage.prompt_tokens', 0), (int) $res->json('usage.completion_tokens', 0));
    }

    private function toOpenAi(array $messages): array
    {
        $out = [];
        foreach ($messages as $m) {
            if ($m['role'] === 'user') {
                $out[] = ['role' => 'user', 'content' => $m['content']];
            } elseif ($m['role'] === 'assistant') {
                $a = ['role' => 'assistant', 'content' => ($m['text'] ?? '') !== '' ? $m['text'] : null];
                if (! empty($m['tool_calls'])) {
                    $a['tool_calls'] = array_map(fn ($c) => ['id' => $c['id'], 'type' => 'function', 'function' => [
                        'name' => $c['name'], 'arguments' => json_encode((object) $c['input']),
                    ]], $m['tool_calls']);
                }
                $out[] = $a;
            } else {
                foreach ($m['results'] as $r) {
                    $out[] = ['role' => 'tool', 'tool_call_id' => $r['id'], 'content' => ($r['is_error'] ? 'Error: ' : '').$r['content']];
                }
            }
        }

        return $out;
    }
}
