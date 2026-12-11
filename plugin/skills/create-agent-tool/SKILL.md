---
name: create-agent-tool
description: Use when the user wants the AI agent to be able to do something new in their Laravel app (look up orders, issue refunds, book appointments, update records) with sonuyadav/laravel-ai-agent. Writes a tool class with the right risk level, input schema, preview and a test.
---
# Create an agent tool

A tool is a small class the agent can call. The model only asks; your code decides whether and how it runs.

## Steps
1. **Name it after the job**, in snake_case: `find_order`, `refund_order`, `book_appointment`. One job per tool.
2. **Pick the risk level** (`SonuYadav\AiAgent\Support\Risk`):
   - `Read`: looks things up, changes nothing. Runs straight away.
   - `Write`: small and reversible (add a note, tag a record). Runs straight away.
   - `Risky`: spends money, contacts a customer, deletes, or touches many records. The run pauses until a person approves.
3. **Create `app/Ai/Tools/<Name>.php`** extending `SonuYadav\AiAgent\Tools\BaseTool`:
   ```php
   namespace App\Ai\Tools;

   use App\Models\Order;
   use SonuYadav\AiAgent\Support\Risk;
   use SonuYadav\AiAgent\Support\ToolContext;
   use SonuYadav\AiAgent\Support\ToolResult;
   use SonuYadav\AiAgent\Tools\BaseTool;

   class RefundOrder extends BaseTool
   {
       public function name(): string { return 'refund_order'; }

       public function description(): string
       {
           return 'Use to refund one of the current customer\'s orders, fully or partly. A person approves every refund before it happens. Returns the refund id.';
       }

       public function inputSchema(): array
       {
           return [
               'type' => 'object',
               'properties' => [
                   'order_number' => ['type' => 'integer', 'description' => 'Order number, for example 1043.'],
                   'amount' => ['type' => 'number', 'minimum' => 0.01, 'description' => 'Amount to refund, for example 42.00.'],
               ],
               'required' => ['order_number', 'amount'],
               'additionalProperties' => false,
           ];
       }

       public function risk(): Risk { return Risk::Risky; }

       public function preview(array $input): string
       {
           return sprintf('Refund %.2f for order %d', $input['amount'], $input['order_number']);
       }

       public function handle(array $input, ToolContext $context): ToolResult
       {
           $order = Order::where('user_id', $context->meta('user_id'))->where('number', $input['order_number'])->first();
           if (! $order) {
               return ToolResult::error("No order {$input['order_number']} for this customer.", 'Ask the customer to check the number.');
           }
           if ($input['amount'] > $order->refundable_amount) {
               return ToolResult::error('Amount is more than the refundable amount.', "At most {$order->refundable_amount} can be refunded.");
           }
           $refund = $order->refund($input['amount'], approvedBy: $context->approvedBy);

           return ToolResult::ok("Refunded {$input['amount']} for order {$order->number}. Refund id {$refund->id}.");
       }
   }
   ```
4. **Rules every tool follows:**
   - Scope every query by `$context->meta('user_id')` (or account id). Never trust ids for ownership from the model.
   - Business rules (limits, amounts, permissions) are checked in `handle()`, not described in the prompt.
   - Return short results: ids and one-line summaries. Return `ToolResult::error(problem, howToFix)` for anything the model can correct.
   - Give an example value in every property `description`.
5. **Register it** in the agent's `->tools([...])` list.
6. **Write a test** with `Http::fake()` that makes the model call the tool, and assert the outcome. For a Risky tool, assert nothing happens before approval, then approve with `app(\SonuYadav\AiAgent\Approvals::class)->approve($run->pendingActions()->first(), by: 'test')` and assert it ran once.
7. Run the tests.

## Pitfalls
- A tool that "can't fail" still gets bad input: the package validates types against your schema, but business checks are yours.
- Do not keep state on the tool object between calls; a paused run rebuilds tools from the container.
