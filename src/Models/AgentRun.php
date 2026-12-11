<?php

namespace SonuYadav\AiAgent\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One agent run: the transcript, what it cost in tokens, and where it stopped.
 *
 * @property string $status
 */
class AgentRun extends Model
{
    public const RUNNING = 'running';
    public const COMPLETED = 'completed';
    public const NEEDS_APPROVAL = 'needs_approval';
    public const LIMIT_REACHED = 'limit_reached';
    public const FAILED = 'failed';

    protected $table = 'ai_agent_runs';

    protected $guarded = [];

    protected $casts = [
        'tool_classes' => 'array',
        'messages' => 'array',
        'pending_results' => 'array',
        'meta' => 'array',
    ];

    public function pendingActions(): HasMany
    {
        return $this->hasMany(PendingAction::class, 'agent_run_id');
    }

    public function needsApproval(): bool
    {
        return $this->status === self::NEEDS_APPROVAL;
    }
}
