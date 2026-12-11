---
name: add-provider
description: Use when adding support for a new model provider (another vendor, a gateway, a self-hosted model) to laravel-ai-agent. Walks through the adapter, the factory, config and tests.
---
# Add a model provider

## Steps
1. Read `src/Contracts/Provider.php` for the neutral message shape, and `src/Providers/AnthropicProvider.php` as the reference adapter.
2. Create `src/Providers/<Name>Provider.php` implementing `Provider::chat()`:
   - Translate neutral messages: user text, assistant text plus `tool_calls`, and `tool` results (keep the call ids).
   - Translate tool definitions (`name`, `description`, `input_schema`) to the provider's tool format.
   - Map the provider's stop reason to `end`, `tool_calls`, `max_tokens` or `other`.
   - Return input and output token counts, including cached tokens if the provider reports them.
   - Throw a `RuntimeException` with the provider's error message on HTTP failure (the runner turns it into a failed run).
3. Register it in `ProviderFactory::make()` and add a `providers.<name>` block in `config/ai-agent.php` (key from env, model, base URL).
4. Add a test in `tests/Feature` that fakes two responses (a tool call, then a final answer) and asserts the request shape, the tool result round trip and the final text.
5. Run `vendor/bin/phpunit` and update the README provider table.

## Pitfalls
- Some APIs return tool arguments as a JSON string: decode them to an array.
- Tool results must reference the exact call id the model sent, in the same order.
- Never put the API key in logs or exception messages.
