<?php

namespace SonuYadav\AiAgent;

use RuntimeException;
use SonuYadav\AiAgent\Jobs\ResumeAgentJob;
use SonuYadav\AiAgent\Models\AgentRun;
use SonuYadav\AiAgent\Models\PendingAction;

/**
 * Decide pending actions from your admin UI or API:
 *
 *   app(Approvals::class)->approve($action, by: $user->email);
 *   app(Approvals::class)->reject($action, by: $user->email, reason: 'Refund over limit');
 *
 * When the last pending action of a step is decided, the run resumes (now, or on the queue when
 * config('ai-agent.resume') is "queue").
 */
class Approvals
{
    public function __construct(private readonly AgentRunner $runner) {}

    public function approve(PendingAction $action, string $by): AgentRun
    {
        return $this->decide($action, PendingAction::APPROVED, $by, null);
    }

    public function reject(PendingAction $action, string $by, ?string $reason = null): AgentRun
    {
        return $this->decide($action, PendingAction::REJECTED, $by, $reason);
    }

    private function decide(PendingAction $action, string $status, string $by, ?string $reason): AgentRun
    {
        // Lock the row so two people cannot decide the same action twice.
        $updated = PendingAction::whereKey($action->getKey())->where('status', PendingAction::PENDING)
            ->update(['status' => $status, 'decided_by' => $by, 'reason' => $reason, 'decided_at' => now()]);
        if ($updated === 0) {
            throw new RuntimeException("Action {$action->getKey()} was already decided.");
        }

        $run = $action->run()->firstOrFail();
        if ($run->pendingActions()->where('status', PendingAction::PENDING)->exists()) {
            return $run;
        }

        if (config('ai-agent.resume', 'sync') === 'queue') {
            ResumeAgentJob::dispatch($run->id)->onQueue(config('ai-agent.queue'));

            return $run;
        }

        return $this->runner->resume($run);
    }
}
