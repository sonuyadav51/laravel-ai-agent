# laravel-ai-agent

A Laravel package for controlled AI agents: tool calling with Claude or OpenAI, human approval for risky tools, queued runs, limits and run logs. Namespace `SonuYadav\AiAgent`, PHP 8.3+, Laravel 12 and 13.

## Commands
- Tests: `vendor/bin/phpunit` (Orchestra Testbench, SQLite in memory, HTTP faked; no API keys needed)
- Lint one file: `php -l path/to/file.php` (a hook runs this after every PHP edit)

## How it fits together
- `src/Agent.php`: the public builder (`system`, `tools`, `meta`, `using`, `run`, `queue`, `continue`).
- `src/AgentRunner.php`: the loop. Limits, input validation, risky-tool pause and resume all live here.
- `src/Approvals.php`: approve or reject a `PendingAction`; the run resumes when the step's last action is decided.
- `src/Providers/*`: one adapter per provider. They translate the neutral transcript (see `Contracts/Provider.php`) to the provider's API.
- `src/Support/InputValidator.php`: JSON Schema subset, messages written for the model.

## Rules
- Decisions belong in code, not prompts: risk level, validation and limits are enforced in `AgentRunner`, because models change and prompts get ignored.
- Never call a real API in tests; use `Http::fake()` with responses shaped like the real API (see `tests/TestCase.php` helpers).
- A paused run must be resumable from the database alone: tools are stored as class names and rebuilt from the container, so never keep state in tool instances between steps.
- Keep the transcript provider-neutral; provider-specific shapes stay inside the adapter.
- Every new behaviour gets a test in `tests/Feature`. Run the full suite before finishing.
- Plain hyphens only in docs and messages (no em or en dashes).

## Skills in this repo
- `.claude/skills/add-provider`: add a new model provider adapter.
- For people using the package in their app, the skills live in `plugin/` and install with `/plugin marketplace add sonuyadav51/laravel-ai-agent`.
