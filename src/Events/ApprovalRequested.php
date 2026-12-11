<?php

namespace SonuYadav\AiAgent\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Collection;
use SonuYadav\AiAgent\Models\AgentRun;

/** A run paused at a risky tool. Listen to this to notify a person (email, Slack, your admin UI). */
class ApprovalRequested
{
    use Dispatchable;

    /** @param Collection<int, \SonuYadav\AiAgent\Models\PendingAction> $actions */
    public function __construct(public readonly AgentRun $run, public readonly Collection $actions) {}
}
