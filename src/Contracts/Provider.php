<?php

namespace SonuYadav\AiAgent\Contracts;

use SonuYadav\AiAgent\Support\ProviderResponse;

/**
 * A model provider. Messages use one neutral shape so a run can switch providers:
 *   ['role' => 'user', 'content' => 'text']
 *   ['role' => 'assistant', 'text' => '...', 'tool_calls' => [['id', 'name', 'input'], ...]]
 *   ['role' => 'tool', 'results' => [['id', 'content', 'is_error'], ...]]
 */
interface Provider
{
    /** @param list<array{name: string, description: string, input_schema: array}> $tools */
    public function chat(string $system, array $messages, array $tools, int $maxTokens): ProviderResponse;
}
