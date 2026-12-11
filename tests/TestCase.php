<?php

namespace SonuYadav\AiAgent\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use SonuYadav\AiAgent\AiAgentServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [AiAgentServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('ai-agent.providers.anthropic.api_key', 'test-key');
        $app['config']->set('ai-agent.providers.openai.api_key', 'test-key');
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }

    /** An Anthropic Messages API reply. */
    protected function claude(array $content, string $stop = 'end_turn', int $in = 100, int $out = 20): array
    {
        return ['id' => 'msg_'.uniqid(), 'type' => 'message', 'role' => 'assistant', 'content' => $content, 'stop_reason' => $stop, 'usage' => ['input_tokens' => $in, 'output_tokens' => $out]];
    }

    protected function text(string $t): array
    {
        return ['type' => 'text', 'text' => $t];
    }

    protected function toolUse(string $id, string $name, array $input): array
    {
        return ['type' => 'tool_use', 'id' => $id, 'name' => $name, 'input' => $input];
    }
}
