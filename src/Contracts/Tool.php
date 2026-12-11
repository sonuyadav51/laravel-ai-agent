<?php

namespace SonuYadav\AiAgent\Contracts;

use SonuYadav\AiAgent\Support\Risk;
use SonuYadav\AiAgent\Support\ToolContext;
use SonuYadav\AiAgent\Support\ToolResult;

/**
 * A tool the agent can call. Tools are resolved from the container by class name, so they can
 * take dependencies in their constructor and can be rebuilt when a paused run is resumed.
 */
interface Tool
{
    /** Short snake_case name named after the job, for example "find_orders". */
    public function name(): string;

    /** When to use it and what it returns. The model chooses tools by reading this. */
    public function description(): string;

    /** JSON Schema for the input object. Give an example in each property description. */
    public function inputSchema(): array;

    public function risk(): Risk;

    /** For Risky tools: one sentence a person can approve, for example "Refund $42 to Jane for order 1043". */
    public function preview(array $input): string;

    public function handle(array $input, ToolContext $context): ToolResult;
}
