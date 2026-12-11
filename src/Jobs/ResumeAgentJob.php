<?php

namespace SonuYadav\AiAgent\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use SonuYadav\AiAgent\AgentRunner;
use SonuYadav\AiAgent\Models\AgentRun;

class ResumeAgentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $runId) {}

    public function handle(AgentRunner $runner): void
    {
        $runner->resume(AgentRun::findOrFail($this->runId));
    }
}
