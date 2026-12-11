<?php

namespace SonuYadav\AiAgent\Support;

use SonuYadav\AiAgent\Models\AgentRun;

/** Passed to every tool: the run (with its meta, for example the user or account id) and who approved, if anyone. */
final class ToolContext
{
    public function __construct(public readonly AgentRun $run, public readonly ?string $approvedBy = null) {}

    public function meta(string $key, mixed $default = null): mixed
    {
        return data_get($this->run->meta ?? [], $key, $default);
    }
}
