<?php

namespace SonuYadav\AiAgent;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use SonuYadav\AiAgent\Contracts\Tool;
use SonuYadav\AiAgent\Events\AgentRunFinished;
use SonuYadav\AiAgent\Events\ApprovalRequested;
use SonuYadav\AiAgent\Events\ToolExecuted;
use SonuYadav\AiAgent\Models\AgentRun;
use SonuYadav\AiAgent\Models\PendingAction;
use SonuYadav\AiAgent\Providers\ProviderFactory;
use SonuYadav\AiAgent\Support\InputValidator;
use SonuYadav\AiAgent\Support\Risk;
use SonuYadav\AiAgent\Support\ToolContext;
use SonuYadav\AiAgent\Support\ToolResult;
use Throwable;

/**
 * The agent loop: ask the model, run the tools it asks for, repeat until it answers, a limit is
 * hit, or a risky tool needs a person. Everything that matters is decided here in code: which
 * tools exist, what input is valid, what needs approval, and when to stop.
 */
class AgentRunner
{
    public function __construct(private readonly ProviderFactory $providers) {}

    public function process(AgentRun $run): AgentRun
    {
        $limits = config('ai-agent.limits');
        $tools = $this->tools($run);
        $definitions = array_values(array_map(fn (Tool $t) => [
            'name' => $t->name(), 'description' => $t->description(), 'input_schema' => $t->inputSchema(),
        ], $tools));
        $started = microtime(true);
        $run->forceFill(['status' => AgentRun::RUNNING])->save();

        while (true) {
            if ($run->steps >= $limits['max_steps']) {
                return $this->finish($run, AgentRun::LIMIT_REACHED, "Stopped after {$run->steps} model calls (max_steps).");
            }
            if ($run->input_tokens >= $limits['max_input_tokens_per_run']) {
                return $this->finish($run, AgentRun::LIMIT_REACHED, 'Stopped: input token budget for this run used up.');
            }
            if (microtime(true) - $started > $limits['max_seconds']) {
                return $this->finish($run, AgentRun::LIMIT_REACHED, 'Stopped: time limit for this run reached.');
            }

            try {
                $reply = $this->providers->make($run->provider)->chat($run->system, $run->messages, $definitions, $limits['max_tokens']);
            } catch (Throwable $e) {
                return $this->finish($run, AgentRun::FAILED, $e->getMessage());
            }

            $messages = $run->messages;
            $messages[] = ['role' => 'assistant', 'text' => $reply->text, 'tool_calls' => $reply->toolCalls];
            $run->forceFill([
                'messages' => $messages,
                'steps' => $run->steps + 1,
                'input_tokens' => $run->input_tokens + $reply->inputTokens,
                'output_tokens' => $run->output_tokens + $reply->outputTokens,
            ]);

            if ($reply->toolCalls === []) {
                $run->final_text = $reply->text;
                $note = $reply->stop === 'max_tokens' ? 'Answer was cut off at max_tokens.' : null;

                return $this->finish($run, AgentRun::COMPLETED, $note);
            }

            [$results, $risky] = $this->runCalls($run, $tools, $reply->toolCalls);

            if ($risky !== []) {
                return $this->pause($run, $results, $risky, $tools);
            }

            $run->messages = [...$run->messages, ['role' => 'tool', 'results' => $results]];
            $run->save();
        }
    }

    /** Continue a paused run once every pending action of its last step has been decided. */
    public function resume(AgentRun $run): AgentRun
    {
        if ($run->status !== AgentRun::NEEDS_APPROVAL) {
            throw new RuntimeException("Run {$run->id} is {$run->status}, not waiting for approval.");
        }
        $actions = $run->pendingActions()->whereIn('tool_call_id', $this->lastCallIds($run))->get();
        if ($actions->contains('status', PendingAction::PENDING)) {
            throw new RuntimeException("Run {$run->id} still has actions waiting for a decision.");
        }

        $tools = $this->tools($run);
        $byId = collect($run->pending_results ?? [])->keyBy('id');
        foreach ($actions as $action) {
            if ($action->status === PendingAction::APPROVED) {
                $result = $this->execute($run, $tools[$action->tool], $action->input, $action->decided_by);
            } else {
                $result = ToolResult::error('A person rejected this action'.($action->reason ? ": {$action->reason}" : '').'.', 'Do not try it again. Tell the user it was not done and why, or offer another option.');
            }
            $byId[$action->tool_call_id] = ['id' => $action->tool_call_id, 'content' => $result->content, 'is_error' => $result->isError];
        }

        // Keep results in the order the model asked for them.
        $ordered = array_values(array_map(fn ($id) => $byId[$id], $this->lastCallIds($run)));
        $run->forceFill(['messages' => [...$run->messages, ['role' => 'tool', 'results' => $ordered]], 'pending_results' => null])->save();

        return $this->process($run);
    }

    /** @return array{0: list<array>, 1: list<array>} results for calls that ran, and risky calls that wait */
    private function runCalls(AgentRun $run, array $tools, array $calls): array
    {
        $results = [];
        $risky = [];
        foreach ($calls as $call) {
            $tool = $tools[$call['name']] ?? null;
            if (! $tool) {
                $r = ToolResult::error("There is no tool called \"{$call['name']}\".", 'Available tools: '.implode(', ', array_keys($tools)).'.');
            } elseif ($problems = InputValidator::validate($tool->inputSchema(), $call['input'])) {
                $r = ToolResult::error('Invalid input: '.implode(' ', $problems), 'Fix the input and call the tool again.');
            } elseif ($tool->risk() === Risk::Risky) {
                $risky[] = $call;

                continue;
            } else {
                $r = $this->execute($run, $tool, $call['input']);
            }
            $results[] = ['id' => $call['id'], 'content' => $r->content, 'is_error' => $r->isError];
        }

        return [$results, $risky];
    }

    private function execute(AgentRun $run, Tool $tool, array $input, ?string $approvedBy = null): ToolResult
    {
        $t = microtime(true);
        try {
            $result = $tool->handle($input, new ToolContext($run, $approvedBy));
        } catch (Throwable $e) {
            report($e);
            $result = ToolResult::error("The tool {$tool->name()} failed: {$e->getMessage()}", 'Try a different approach, or tell the user it could not be done.');
        }
        ToolExecuted::dispatch($run, $tool->name(), $input, ! $result->isError, (int) ((microtime(true) - $t) * 1000));

        return $result;
    }

    private function pause(AgentRun $run, array $results, array $risky, array $tools): AgentRun
    {
        $actions = DB::transaction(function () use ($run, $results, $risky, $tools) {
            $run->forceFill(['status' => AgentRun::NEEDS_APPROVAL, 'pending_results' => $results])->save();

            return collect($risky)->map(fn ($call) => $run->pendingActions()->create([
                'tool_call_id' => $call['id'],
                'tool' => $call['name'],
                'input' => $call['input'],
                'preview' => $tools[$call['name']]->preview($call['input']),
                'status' => PendingAction::PENDING,
            ]));
        });
        ApprovalRequested::dispatch($run, $actions);

        return $run;
    }

    private function finish(AgentRun $run, string $status, ?string $error = null): AgentRun
    {
        $run->forceFill(['status' => $status, 'error' => $error])->save();
        AgentRunFinished::dispatch($run);

        return $run;
    }

    /** @return array<string, Tool> */
    private function tools(AgentRun $run): array
    {
        $tools = [];
        foreach ($run->tool_classes ?? [] as $class) {
            $tool = app($class);
            if (! $tool instanceof Tool) throw new RuntimeException("{$class} must implement ".Tool::class.'.');
            $tools[$tool->name()] = $tool;
        }

        return $tools;
    }

    /** @return list<string> */
    private function lastCallIds(AgentRun $run): array
    {
        $last = collect($run->messages)->last(fn ($m) => $m['role'] === 'assistant');

        return array_column($last['tool_calls'] ?? [], 'id');
    }
}
