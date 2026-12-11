<?php

namespace SonuYadav\AiAgent\Tests\Fixtures;

use SonuYadav\AiAgent\Support\Risk;
use SonuYadav\AiAgent\Support\ToolContext;
use SonuYadav\AiAgent\Support\ToolResult;
use SonuYadav\AiAgent\Tools\BaseTool;

class RefundOrder extends BaseTool
{
    public static array $refunded = [];

    public function name(): string { return 'refund_order'; }

    public function description(): string { return 'Use to refund an order. A person must approve it first.'; }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'order' => ['type' => 'integer', 'description' => 'Order number, for example 1043.'],
            'amount' => ['type' => 'number', 'minimum' => 0.01, 'maximum' => 500, 'description' => 'Amount, for example 42.00.'],
        ], 'required' => ['order', 'amount'], 'additionalProperties' => false];
    }

    public function risk(): Risk { return Risk::Risky; }

    public function preview(array $input): string { return sprintf('Refund %.2f for order %d', $input['amount'], $input['order']); }

    public function handle(array $input, ToolContext $context): ToolResult
    {
        self::$refunded[] = [$input['order'], $input['amount'], $context->approvedBy];

        return ToolResult::ok("Refunded {$input['amount']} for order {$input['order']}.");
    }
}
