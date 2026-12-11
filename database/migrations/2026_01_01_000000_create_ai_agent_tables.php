<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_agent_runs', function (Blueprint $table) {
            $table->id();
            $table->string('status', 32)->index();     // running, completed, needs_approval, limit_reached, failed
            $table->string('provider', 32);
            $table->text('system');
            $table->json('tool_classes');              // tools are rebuilt from these when a run resumes
            $table->json('messages');                  // the neutral transcript
            $table->json('pending_results')->nullable(); // tool results waiting for approvals in the same step
            $table->text('final_text')->nullable();
            $table->unsignedInteger('steps')->default(0);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->json('meta')->nullable();          // your ids: user, account, conversation
            $table->text('error')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_agent_pending_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_run_id')->constrained('ai_agent_runs')->cascadeOnDelete();
            $table->string('tool_call_id');
            $table->string('tool');
            $table->json('input');
            $table->text('preview');
            $table->string('status', 16)->default('pending')->index(); // pending, approved, rejected
            $table->string('decided_by')->nullable();
            $table->text('reason')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_agent_pending_actions');
        Schema::dropIfExists('ai_agent_runs');
    }
};
