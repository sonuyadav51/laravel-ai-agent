<?php

namespace SonuYadav\AiAgent\Support;

/** One model reply in a provider-neutral shape. */
final class ProviderResponse
{
    /**
     * @param  list<array{id: string, name: string, input: array}>  $toolCalls
     * @param  'end'|'tool_calls'|'max_tokens'|'other'  $stop
     */
    public function __construct(
        public readonly string $text,
        public readonly array $toolCalls,
        public readonly string $stop,
        public readonly int $inputTokens,
        public readonly int $outputTokens,
    ) {}
}
