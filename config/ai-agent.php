<?php

return [
    // Which provider runs the agent: "anthropic" or "openai".
    'provider' => env('AI_AGENT_PROVIDER', 'anthropic'),

    'providers' => [
        'anthropic' => [
            'api_key' => env('ANTHROPIC_API_KEY'),
            'model' => env('AI_AGENT_ANTHROPIC_MODEL', 'claude-sonnet-5-5'),
            'base_url' => env('AI_AGENT_ANTHROPIC_URL', 'https://api.anthropic.com/v1'),
            'version' => '2023-06-01',
        ],
        'openai' => [
            'api_key' => env('OPENAI_API_KEY'),
            'model' => env('AI_AGENT_OPENAI_MODEL', 'gpt-5-mini'),
            'base_url' => env('AI_AGENT_OPENAI_URL', 'https://api.openai.com/v1'),
        ],
    ],

    // Hard limits, enforced in code. Hitting one ends the run with a clear status, never an exception.
    'limits' => [
        'max_steps' => (int) env('AI_AGENT_MAX_STEPS', 8),          // model calls per run
        'max_tokens' => (int) env('AI_AGENT_MAX_TOKENS', 1024),     // per model call
        'max_seconds' => (int) env('AI_AGENT_MAX_SECONDS', 120),    // wall clock per run
        'max_input_tokens_per_run' => (int) env('AI_AGENT_MAX_INPUT_TOKENS', 200000),
        'timeout' => (int) env('AI_AGENT_HTTP_TIMEOUT', 60),        // per HTTP call
    ],

    // Runs and pending actions older than this are deleted by `php artisan ai-agent:prune`.
    // Schedule it daily: runs hold customer messages and tool data.
    'retention_days' => (int) env('AI_AGENT_RETENTION_DAYS', 30),

    // After the last pending action of a step is decided: "sync" resumes the run in the same request,
    // "queue" resumes it in ResumeAgentJob.
    'resume' => env('AI_AGENT_RESUME', 'sync'),

    // Queue used by RunAgentJob and ResumeAgentJob.
    'queue' => env('AI_AGENT_QUEUE', 'default'),
];
