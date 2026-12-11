<?php

namespace SonuYadav\AiAgent\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use SonuYadav\AiAgent\Agent;
use SonuYadav\AiAgent\Approvals;
use SonuYadav\AiAgent\Events\ApprovalRequested;
use SonuYadav\AiAgent\Models\AgentRun;
use SonuYadav\AiAgent\Tests\Fixtures\LookupOrder;
use SonuYadav\AiAgent\Tests\Fixtures\RefundOrder;
use SonuYadav\AiAgent\Tests\TestCase;

class AgentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        LookupOrder::$calls = 0;
        RefundOrder::$refunded = [];
    }

    private function agent(): Agent
    {
        return Agent::make()->system('You help store customers.')->tools([LookupOrder::class, RefundOrder::class])->meta(['customer' => 'Jane']);
    }

    public function test_answers_without_tools(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response($this->claude([$this->text('Hello!')]))]);
        $run = $this->agent()->run('Hi');
        $this->assertSame(AgentRun::COMPLETED, $run->status);
        $this->assertSame('Hello!', $run->final_text);
        $this->assertSame(1, $run->steps);
        Http::assertSent(fn (Request $r) => $r->hasHeader('x-api-key', 'test-key') && $r['tools'][0]['name'] === 'lookup_order' && $r['system'][0]['cache_control']['type'] === 'ephemeral');
    }

    public function test_runs_a_read_tool_and_sends_the_result_back(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($this->claude([$this->toolUse('t1', 'lookup_order', ['order' => 1043])], 'tool_use'))
            ->push($this->claude([$this->text('Your order 1043 has shipped.')]))]);
        $run = $this->agent()->run('Where is order 1043?');
        $this->assertSame(AgentRun::COMPLETED, $run->status);
        $this->assertSame(1, LookupOrder::$calls);
        $this->assertSame(2, $run->steps);
        $this->assertSame(200, $run->input_tokens);
        Http::assertSent(function (Request $r) {
            $messages = $r['messages'];
            $last = end($messages);
            return $last['role'] === 'user' && ($last['content'][0]['type'] ?? '') === 'tool_result'
                && $last['content'][0]['tool_use_id'] === 't1' && str_contains($last['content'][0]['content'], 'customer Jane');
        });
    }

    public function test_invalid_input_goes_back_to_the_model_as_a_fixable_error(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($this->claude([$this->toolUse('t1', 'lookup_order', ['order' => 'abc'])], 'tool_use'))
            ->push($this->claude([$this->text('Sorry, which order number?')]))]);
        $run = $this->agent()->run('Check my order');
        $this->assertSame(0, LookupOrder::$calls);
        $results = collect($run->messages)->firstWhere('role', 'tool')['results'];
        $this->assertTrue($results[0]['is_error']);
        $this->assertStringContainsString('input.order must be integer', $results[0]['content']);
    }

    public function test_unknown_tool_and_tool_exception_are_reported_not_thrown(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($this->claude([$this->toolUse('t1', 'delete_everything', []), $this->toolUse('t2', 'lookup_order', ['order' => 9999])], 'tool_use'))
            ->push($this->claude([$this->text('I could not do that.')]))]);
        $run = $this->agent()->run('Do it');
        $results = collect($run->messages)->firstWhere('role', 'tool')['results'];
        $this->assertStringContainsString('There is no tool called', $results[0]['content']);
        $this->assertStringContainsString('database unavailable', $results[1]['content']);
        $this->assertSame(AgentRun::COMPLETED, $run->status);
    }

    public function test_risky_tool_pauses_until_a_person_approves(): void
    {
        Event::fake([ApprovalRequested::class]);
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($this->claude([$this->text('Refunding.'), $this->toolUse('t1', 'lookup_order', ['order' => 1043]), $this->toolUse('t2', 'refund_order', ['order' => 1043, 'amount' => 42])], 'tool_use'))
            ->push($this->claude([$this->text('Done, refunded 42.00.')]))]);

        $run = $this->agent()->run('Refund order 1043');
        $this->assertSame(AgentRun::NEEDS_APPROVAL, $run->status);
        $this->assertSame([], RefundOrder::$refunded, 'refund must not run before approval');
        $action = $run->pendingActions()->first();
        $this->assertSame('Refund 42.00 for order 1043', $action->preview);
        Event::assertDispatched(ApprovalRequested::class);

        $run = app(Approvals::class)->approve($action, by: 'admin@example.com');
        $this->assertSame(AgentRun::COMPLETED, $run->fresh()->status);
        $this->assertSame([[1043, 42, 'admin@example.com']], RefundOrder::$refunded);
        $toolMsg = collect($run->fresh()->messages)->where('role', 'tool')->last();
        $this->assertSame(['t1', 't2'], array_column($toolMsg['results'], 'id'), 'results keep the order of the calls');
    }

    public function test_rejection_is_told_to_the_model_and_nothing_runs(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($this->claude([$this->toolUse('t1', 'refund_order', ['order' => 7, 'amount' => 10])], 'tool_use'))
            ->push($this->claude([$this->text('The refund was not approved.')]))]);
        $run = $this->agent()->run('Refund order 7');
        $run = app(Approvals::class)->reject($run->pendingActions()->first(), by: 'admin', reason: 'Outside the return window');
        $this->assertSame([], RefundOrder::$refunded);
        Http::assertSent(fn (Request $r) => str_contains(json_encode($r['messages']), 'Outside the return window'));
        $this->assertSame(AgentRun::COMPLETED, $run->fresh()->status);
    }

    public function test_an_action_cannot_be_decided_twice(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($this->claude([$this->toolUse('t1', 'refund_order', ['order' => 7, 'amount' => 10])], 'tool_use'))
            ->push($this->claude([$this->text('ok')]))]);
        $run = $this->agent()->run('Refund order 7');
        $action = $run->pendingActions()->first();
        app(Approvals::class)->approve($action, by: 'a');
        $this->expectException(\RuntimeException::class);
        app(Approvals::class)->approve($action, by: 'b');
    }

    public function test_step_limit_stops_a_looping_agent(): void
    {
        config(['ai-agent.limits.max_steps' => 3]);
        Http::fake(['api.anthropic.com/*' => Http::response($this->claude([$this->toolUse('t', 'lookup_order', ['order' => 1])], 'tool_use'))]);
        $run = $this->agent()->run('Loop forever');
        $this->assertSame(AgentRun::LIMIT_REACHED, $run->status);
        $this->assertSame(3, $run->steps);
    }

    public function test_api_errors_fail_the_run_cleanly(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['message' => 'overloaded']], 529)]);
        $run = $this->agent()->run('Hi');
        $this->assertSame(AgentRun::FAILED, $run->status);
        $this->assertStringContainsString('overloaded', $run->error);
    }

    public function test_openai_provider_runs_the_same_loop(): void
    {
        Http::fake(['api.openai.com/*' => Http::sequence()
            ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => null, 'tool_calls' => [['id' => 'c1', 'type' => 'function', 'function' => ['name' => 'lookup_order', 'arguments' => '{"order":5}']]]], 'finish_reason' => 'tool_calls']], 'usage' => ['prompt_tokens' => 50, 'completion_tokens' => 5]])
            ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => 'Order 5 shipped.'], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 60, 'completion_tokens' => 6]])]);
        $run = $this->agent()->using('openai')->run('Order 5?');
        $this->assertSame('Order 5 shipped.', $run->final_text);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'chat/completions') && collect($r['messages'])->contains(fn ($m) => $m['role'] === 'tool' && $m['tool_call_id'] === 'c1'));
    }

    public function test_continue_adds_a_follow_up_message(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($this->claude([$this->text('Hi Jane.')]))
            ->push($this->claude([$this->text('Anything else?')]))]);
        $run = $this->agent()->run('Hi');
        $run = Agent::continue($run, 'Thanks');
        $this->assertSame('Anything else?', $run->final_text);
        $this->assertCount(4, $run->messages);
    }

    public function test_prune_deletes_old_runs(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response($this->claude([$this->text('ok')]))]);
        $old = $this->agent()->run('old');
        $old->forceFill(['updated_at' => now()->subDays(40)])->saveQuietly();
        $this->agent()->run('new');
        $this->artisan('ai-agent:prune', ['--days' => 30])->expectsOutputToContain('Deleted 1 run')->assertSuccessful();
        $this->assertSame(1, AgentRun::count());
    }
}
