---
name: debug-agent-run
description: Use when an AI agent built with sonuyadav/laravel-ai-agent gave a wrong answer, called the wrong tool, looped, failed or got stuck waiting for approval. Reads the stored run and finds the cause.
---
# Debug an agent run

## Steps
1. **Find the run.** `AgentRun::latest()->first()` or by id from your logs. Check `status`, `steps`, `error`, `input_tokens`, `output_tokens`.
2. **Read the transcript** in order (`$run->messages`): user message, each assistant reply with its `tool_calls`, and each `tool` message with `results` (`is_error` marks problems the model saw).
3. **Match the symptom:**
   - `failed`: read `error`. Usually a missing API key, a wrong model name or a provider outage.
   - `limit_reached`: the model kept calling tools. Look for a tool that keeps returning errors or results that do not answer the question; improve the result or the description, not the step limit.
   - `needs_approval` forever: nobody decided the `pendingActions`. Check the `ApprovalRequested` listener and the queue worker if `AI_AGENT_RESUME=queue`.
   - Wrong tool chosen: compare the tool descriptions. Make each say when to use it and when not.
   - Wrong facts: check what the tool returned; the model can only be as right as the data.
4. **Reproduce in a test** with `Http::fake()` returning the same model replies, fix, and keep the test.

## Output
The cause, the evidence (which message or tool result), the fix, and the test that now guards it.
