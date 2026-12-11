<?php

namespace SonuYadav\AiAgent\Providers;

use Closure;
use InvalidArgumentException;
use SonuYadav\AiAgent\Contracts\Provider;

/** Builds providers by name. Add your own (a gateway, another vendor) with extend(). */
class ProviderFactory
{
    /** @var array<string, Closure(array): Provider> */
    private array $custom = [];

    public function extend(string $name, Closure $factory): void
    {
        $this->custom[$name] = $factory;
    }

    public function make(string $name): Provider
    {
        $config = config("ai-agent.providers.{$name}", []);
        $timeout = (int) config('ai-agent.limits.timeout', 60);

        return match (true) {
            isset($this->custom[$name]) => ($this->custom[$name])($config),
            $name === 'anthropic' => new AnthropicProvider($config, $timeout),
            $name === 'openai' => new OpenAiProvider($config, $timeout),
            default => throw new InvalidArgumentException("Unknown AI agent provider \"{$name}\". Use anthropic, openai, or register one with ProviderFactory::extend()."),
        };
    }
}
