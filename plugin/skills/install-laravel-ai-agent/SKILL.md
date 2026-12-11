---
name: install-laravel-ai-agent
description: Use when the user wants to add an AI agent, AI assistant or LLM tool calling to their Laravel app with the sonuyadav/laravel-ai-agent package, or asks to install or set it up. Installs, configures keys and limits, migrates, schedules cleanup and wires a first working agent.
---
# Install laravel-ai-agent in a Laravel app

## Steps
1. **Check the app.** Read `composer.json`: PHP 8.3+ and Laravel 12 or 13 are required. Note whether the app runs a queue worker (look for Horizon, supervisor config or `QUEUE_CONNECTION`).
2. **Install.** `composer require sonuyadav/laravel-ai-agent`
3. **Publish the config** (optional, but makes limits visible): `php artisan vendor:publish --tag=ai-agent-config`
4. **Set the provider and key in `.env`.** Never write a real key into a committed file; ask the user to paste it into `.env` themselves:
   ```
   AI_AGENT_PROVIDER=anthropic        # or openai
   ANTHROPIC_API_KEY=                 # or OPENAI_API_KEY
   AI_AGENT_MAX_STEPS=8
   AI_AGENT_RETENTION_DAYS=30
   ```
   Add the same names with empty values to `.env.example`.
5. **Migrate.** `php artisan migrate` creates `ai_agent_runs` and `ai_agent_pending_actions`.
6. **Schedule cleanup.** Runs contain customer messages. In `routes/console.php`:
   ```php
   use Illuminate\Support\Facades\Schedule;
   Schedule::command('ai-agent:prune')->daily();
   ```
7. **Pick sync or queued runs.** Web requests that wait for an answer can use `->run()`. Long tasks or chat UIs should use `->queue()` with a worker running; set `AI_AGENT_RESUME=queue` so approvals resume on the worker too.
8. **Create a first read-only tool** with the `create-agent-tool` skill, then a first agent call, for example in a controller:
   ```php
   use SonuYadav\AiAgent\Agent;

   $run = Agent::make()
       ->system('You help customers of <store>. Use the tools; never guess order details. If you cannot find something, say so.')
       ->tools([\App\Ai\Tools\FindOrder::class])
       ->meta(['user_id' => $request->user()->id])
       ->run($request->string('message'));

   return ['status' => $run->status, 'answer' => $run->final_text];
   ```
9. **Verify** with a feature test that fakes the provider (`Http::fake()`), then once by hand with the real key.

## Output
Tell the user: what was installed, which `.env` values they must fill in, where the first agent lives, and how to test it.

## Pitfalls
- Scope data with `meta` (for example the logged-in user id) and read it in tools with `$context->meta()`. Never let the model choose whose data to read.
- Keep `max_steps` low (5 to 10). A looping agent stops with status `limit_reached`, not an exception.
