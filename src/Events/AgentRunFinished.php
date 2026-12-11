<?php

namespace SonuYadav\AiAgent\Events;

use Illuminate\Foundation\Events\Dispatchable;
use SonuYadav\AiAgent\Models\AgentRun;

/** A run ended: completed, limit_reached or failed. */
class AgentRunFinished
{
    use Dispatchable;

    public function __construct(public readonly AgentRun $run) {}
}
