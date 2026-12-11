<?php

namespace SonuYadav\AiAgent;

use InvalidArgumentException;
use SonuYadav\AiAgent\Contracts\Tool;
use SonuYadav\AiAgent\Jobs\RunAgentJob;
use SonuYadav\AiAgent\Models\AgentRun;

/**
 * Build and start an agent run.
 *
 *   $run = Agent::make()
 *       ->system('You help customers of an outdoor gear store...')
 *       ->tools([FindOrder::class, RefundOrder::class])
 *       ->meta(['user_id' => $user->id])
 *       ->run('Where is my order 1043?');
 */
class Agent
{
    private string $system = 'You are a helpful assistant. Use the tools to look things up instead of guessing. If you cannot find the answer, say so.';

    /** @var list<class-string<Tool>> */
    private array $tools = [];

    private array $meta = [];

    private ?string $provider = null;

    public function __construct(private readonly AgentRunner $runner) {}

    public static function make(): static
    {
        return app(static::class);
    }

    public function system(string $prompt): static
    {
        $this->system = $prompt;

        return $this;
    }

    /** @param list<class-string<Tool>> $classes Tool classes, resolved from the container. */
    public function tools(array $classes): static
    {
        foreach ($classes as $class) {
            if (! is_string($class) || ! is_subclass_of($class, Tool::class)) {
                throw new InvalidArgumentException('Pass tool class names that implement '.Tool::class.', for example [FindOrder::class].');
            }
        }
        $this->tools = array_values($classes);

        return $this;
    }

    /** Your own ids (user, account, conversation). Tools read them with $context->meta('user_id'). */
    public function meta(array $meta): static
    {
        $this->meta = $meta;

        return $this;
    }

    /** Use a specific provider for this run instead of config('ai-agent.provider'). */
    public function using(string $provider): static
    {
        $this->provider = $provider;

        return $this;
    }

    /** Run now and return the finished, paused or failed run. */
    public function run(string $message): AgentRun
    {
        return $this->runner->process($this->start($message));
    }

    /** Create the run and process it on the queue. Returns immediately. */
    public function queue(string $message): AgentRun
    {
        $run = $this->start($message);
        RunAgentJob::dispatch($run->id)->onQueue(config('ai-agent.queue'));

        return $run;
    }

    /** Add a follow-up user message to a finished run and continue it. */
    public static function continue(AgentRun $run, string $message): AgentRun
    {
        if ($run->status === AgentRun::NEEDS_APPROVAL) {
            throw new InvalidArgumentException('Decide the pending actions before continuing this run.');
        }
        $run->forceFill(['messages' => [...$run->messages, ['role' => 'user', 'content' => $message]], 'final_text' => null, 'error' => null])->save();

        return app(AgentRunner::class)->process($run);
    }

    private function start(string $message): AgentRun
    {
        return AgentRun::create([
            'status' => AgentRun::RUNNING,
            'provider' => $this->provider ?? config('ai-agent.provider'),
            'system' => $this->system,
            'tool_classes' => $this->tools,
            'messages' => [['role' => 'user', 'content' => $message]],
            'meta' => $this->meta,
        ]);
    }
}
