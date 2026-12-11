<?php

namespace SonuYadav\AiAgent\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use SonuYadav\AiAgent\AgentRunner;
use SonuYadav\AiAgent\Models\AgentRun;

class RunAgentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    // Model calls are not safe to repeat blindly (tools may have run), so no automatic retries.
    public int $tries = 1;

    public function __construct(public readonly int $runId) {}

    public function handle(AgentRunner $runner): void
    {
        $runner->process(AgentRun::findOrFail($this->runId));
    }
}
