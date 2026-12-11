<?php

namespace SonuYadav\AiAgent\Console;

use Illuminate\Console\Command;
use SonuYadav\AiAgent\Models\AgentRun;

/** Deletes old runs and their pending actions. Schedule daily: runs hold customer data. */
class PruneCommand extends Command
{
    protected $signature = 'ai-agent:prune {--days= : Keep runs newer than this many days (default: config ai-agent.retention_days)}';

    protected $description = 'Delete AI agent runs older than the retention period';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?? config('ai-agent.retention_days', 30));
        $deleted = 0;
        AgentRun::where('updated_at', '<', now()->subDays($days))->chunkById(500, function ($runs) use (&$deleted) {
            foreach ($runs as $run) {
                $run->delete(); // pending actions cascade
                $deleted++;
            }
        });
        $this->info("Deleted {$deleted} run(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
