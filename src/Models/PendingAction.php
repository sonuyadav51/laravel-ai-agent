<?php

namespace SonuYadav\AiAgent\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A risky tool call waiting for a person: shows exactly what will happen, then is approved or rejected. */
class PendingAction extends Model
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    protected $table = 'ai_agent_pending_actions';

    protected $guarded = [];

    protected $casts = ['input' => 'array', 'decided_at' => 'datetime'];

    public function run(): BelongsTo
    {
        return $this->belongsTo(AgentRun::class, 'agent_run_id');
    }
}
