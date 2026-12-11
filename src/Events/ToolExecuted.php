<?php

namespace SonuYadav\AiAgent\Events;

use Illuminate\Foundation\Events\Dispatchable;
use SonuYadav\AiAgent\Models\AgentRun;

class ToolExecuted
{
    use Dispatchable;

    public function __construct(public readonly AgentRun $run, public readonly string $tool, public readonly array $input, public readonly bool $ok, public readonly int $ms) {}
}
