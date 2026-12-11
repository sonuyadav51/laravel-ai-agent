<?php

namespace SonuYadav\AiAgent\Tests\Fixtures;

use SonuYadav\AiAgent\Support\ToolContext;
use SonuYadav\AiAgent\Support\ToolResult;
use SonuYadav\AiAgent\Tools\BaseTool;

class LookupOrder extends BaseTool
{
    public static int $calls = 0;

    public function name(): string { return 'lookup_order'; }

    public function description(): string { return 'Use to look up an order by number. Returns status and total.'; }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => ['order' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Order number, for example 1043.']], 'required' => ['order']];
    }

    public function handle(array $input, ToolContext $context): ToolResult
    {
        self::$calls++;
        if ($input['order'] === 9999) throw new \RuntimeException('database unavailable');

        return ToolResult::ok("Order {$input['order']}: shipped, total 42.00, customer ".$context->meta('customer', 'unknown'));
    }
}
