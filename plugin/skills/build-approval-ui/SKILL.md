---
name: build-approval-ui
description: Use when the user needs a way for people to approve or reject an AI agent's risky actions (refunds, emails, deletions) in their Laravel app with sonuyadav/laravel-ai-agent. Builds notification, a pending list, approve and reject endpoints with authorization and a confirmation step.
---
# Build the approval flow

When a Risky tool is called, the run stops with status `needs_approval` and a `PendingAction` row holds the tool, input and a one-line `preview`. Someone must approve or reject it.

## Steps
1. **Notify someone.** Listen to `SonuYadav\AiAgent\Events\ApprovalRequested` (it carries `$run` and `$actions`) and send a notification (mail, Slack, database) with each action's `preview` and a link to the approvals page.
2. **List pending actions** for authorized staff only:
   ```php
   PendingAction::where('status', 'pending')->with('run')->latest()->paginate(20);
   ```
   Show the preview, who the run is for (`$action->run->meta`), the time, and the conversation so far (`$action->run->messages`) behind a "details" toggle.
3. **Approve and reject endpoints.** Protect them with a policy or gate. Use POST with CSRF, never GET links in emails that act on click.
   ```php
   use SonuYadav\AiAgent\Approvals;

   public function approve(PendingAction $action, Approvals $approvals) {
       $this->authorize('approve-agent-actions');
       $run = $approvals->approve($action, by: auth()->user()->email);
       return back()->with('status', "Approved: {$action->preview}");
   }

   public function reject(Request $request, PendingAction $action, Approvals $approvals) {
       $this->authorize('approve-agent-actions');
       $approvals->reject($action, by: auth()->user()->email, reason: $request->string('reason'));
       return back()->with('status', 'Rejected.');
   }
   ```
4. **Confirm before acting.** The approve button opens a confirmation dialog that repeats the preview and names the action ("Approve refund of 42.00"), never a plain "OK".
5. **Show the result.** After approval the run continues (now, or on the queue if `AI_AGENT_RESUME=queue`). Show `$run->final_text` or the new status.
6. **Test it**: a feature test where a fake model calls the risky tool, an unauthorized user gets 403, an authorized one approves, and the tool ran exactly once. `Approvals` refuses to decide the same action twice.

## Pitfalls
- Keep approvals out of the model's reach: there is no tool that approves; only your endpoint can.
- Rejections are sent back to the model with your reason, so write reasons a customer could read.
