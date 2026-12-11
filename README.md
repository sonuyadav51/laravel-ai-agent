# laravel-ai-agent

[![Claude Code ready](https://img.shields.io/badge/Claude%20Code-ready-F0B43C?labelColor=1A2233)](#claude-code-ready) ![Laravel 12 and 13](https://img.shields.io/badge/Laravel-12%20%7C%2013-1A2233) ![Tests](https://github.com/sonuyadav51/laravel-ai-agent/actions/workflows/ci.yml/badge.svg)

**Controlled AI agents for Laravel.** Give an LLM tools to do real work in your app, and keep the decisions in your code: which tools exist, what input is valid, which actions need a person's approval, and when to stop.

- **Tool calling with Claude or OpenAI** through one API. Add other providers with an adapter.
- **Human approval for risky actions.** Mark a tool `Risk::Risky` and the run pauses with a one-line preview ("Refund 42.00 for order 1043") until someone approves or rejects it. Rejections are explained to the model.
- **Limits in code**: max model calls, time and input tokens per run. A looping agent stops with a clear status, never an exception.
- **Input validation** against each tool's JSON Schema, with errors written so the model can fix its call.
- **Every run stored**: the transcript, tool calls, token use and status, plus `ai-agent:prune` to delete old runs on a schedule.
- **Queued runs and resumes**, events for notifications, and prompt caching on Claude.

## Install

```bash
composer require sonuyadav/laravel-ai-agent
php artisan migrate
```

Set the provider in `.env`:

```
AI_AGENT_PROVIDER=anthropic     # or openai
ANTHROPIC_API_KEY=...           # or OPENAI_API_KEY
```

Optional: `php artisan vendor:publish --tag=ai-agent-config` and schedule cleanup in `routes/console.php`: `Schedule::command('ai-agent:prune')->daily();`

## Use it

```php
use SonuYadav\AiAgent\Agent;

$run = Agent::make()
    ->system('You help customers of an outdoor gear store. Use the tools; never guess order details.')
    ->tools([FindOrder::class, RefundOrder::class])
    ->meta(['user_id' => $request->user()->id])   // tools read this to scope data
    ->run('My order 1043 arrived broken, can I get my money back?');

$run->status;      // completed, needs_approval, limit_reached or failed
$run->final_text;  // the answer, when completed
```

A tool is a small class:

```php
use SonuYadav\AiAgent\Tools\BaseTool;
use SonuYadav\AiAgent\Support\{Risk, ToolContext, ToolResult};

class RefundOrder extends BaseTool
{
    public function name(): string { return 'refund_order'; }
    public function description(): string { return 'Use to refund one of the current customer\'s orders. A person approves every refund first.'; }
    public function inputSchema(): array
    {
        return ['type' => 'object', 'required' => ['order_number', 'amount'], 'additionalProperties' => false, 'properties' => [
            'order_number' => ['type' => 'integer', 'description' => 'Order number, for example 1043.'],
            'amount' => ['type' => 'number', 'minimum' => 0.01, 'description' => 'Amount, for example 42.00.'],
        ]];
    }
    public function risk(): Risk { return Risk::Risky; }
    public function preview(array $input): string { return "Refund {$input['amount']} for order {$input['order_number']}"; }

    public function handle(array $input, ToolContext $context): ToolResult
    {
        $order = Order::where('user_id', $context->meta('user_id'))->where('number', $input['order_number'])->first();
        if (! $order) return ToolResult::error('No such order for this customer.', 'Ask the customer to check the number.');
        // ... refund, then:
        return ToolResult::ok("Refunded {$input['amount']} for order {$order->number}.");
    }
}
```

Approve or reject from your admin UI:

```php
use SonuYadav\AiAgent\Approvals;
use SonuYadav\AiAgent\Events\ApprovalRequested;   // listen to notify someone

app(Approvals::class)->approve($action, by: $user->email);
app(Approvals::class)->reject($action, by: $user->email, reason: 'Outside the return window');
```

More: `->queue($message)` runs on the queue, `Agent::continue($run, 'follow-up')` continues a conversation, `->using('openai')` picks a provider per run.

| Provider | Config key | API |
|---|---|---|
| Anthropic (Claude) | `anthropic` | Messages API with tool use and prompt caching |
| OpenAI and compatible APIs | `openai` | Chat Completions with function tools |
| Your own | `ProviderFactory::extend()` | Implement `Contracts\Provider` |

## Claude Code ready

This repo is set up so Claude Code can do the work for you.

**In your own Laravel app**, install the plugin and ask in plain words:

```
/plugin marketplace add sonuyadav51/laravel-ai-agent
/plugin install laravel-ai-agent@laravel-ai-agent
```

Then: "add an AI agent that answers order questions", "create a tool that refunds orders", "build the approval page". The plugin brings four skills (install, create a tool, build the approval flow, debug a run) and a reviewer agent that checks every tool for data scoping, risk level and schema quality. Tested: in a fresh Laravel 13 app, Claude Code picked up the skill and wrote a correctly scoped, read-only tool with a test.

**Working on this package**: open the repo in Claude Code. `CLAUDE.md` explains the design and rules, a skill covers adding providers, and hooks block dangerous commands, protect `.env` and lock files, scan commits for secrets and lint every PHP file Claude edits.

## Tests

```bash
composer install && vendor/bin/phpunit
```

13 tests with faked provider responses cover the tool loop, validation errors, risky-tool approval and rejection, double decisions, the step limit, API failures, the OpenAI adapter, follow-ups and pruning. The package is also installed into a fresh Laravel 13 app in CI.

## License

MIT. Made by [Sonu Yadav](https://sonuyadav.in). Background reading: the free [LLM engineering playbook](https://sonuyadav.in/playbook/), especially the chapters on tool calling and on safety and human approval.
