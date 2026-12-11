<?php

namespace SonuYadav\AiAgent;

use Illuminate\Support\ServiceProvider;
use SonuYadav\AiAgent\Console\PruneCommand;
use SonuYadav\AiAgent\Providers\ProviderFactory;

class AiAgentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/ai-agent.php', 'ai-agent');
        $this->app->singleton(ProviderFactory::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/ai-agent.php' => config_path('ai-agent.php')], 'ai-agent-config');
            $this->publishes([__DIR__.'/../database/migrations' => database_path('migrations')], 'ai-agent-migrations');
            $this->commands([PruneCommand::class]);
        }
    }
}
