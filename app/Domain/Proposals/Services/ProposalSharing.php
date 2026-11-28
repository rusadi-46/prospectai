<?php

namespace App\Domain\Proposals\Services;

use App\Domain\CRM\Models\CrmActivity;
use App\Domain\Leads\Models\Lead;
use App\Domain\Proposals\Models\Proposal;
use App\Domain\Sales\Models\SalesTask;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Online proposal link: share it, record when the client opens it, and take the client's answer.
 * Every step leaves a CRM activity on the lead, and sharing schedules the follow-ups.
 */
class ProposalSharing
{
    public const RESPONSES = ['accept', 'call', 'question', 'decline'];

    /** Lead stage after each client answer; never moves a lead backwards from won/lost. */
    private const LEAD_STAGE = ['accept' => 'negotiation', 'call' => 'meeting', 'question' => 'replied', 'decline' => 'lost'];

    /** Creates (or keeps) the link. An approved proposal counts as sent from this moment. */
    public function share(Proposal $proposal, ?int $userId): string
    {
        if (! $proposal->share_token) {
            $proposal->share_token = Str::random(40);
            $proposal->shared_at = now();
        }
        if ($proposal->status === 'approved') {
            $proposal->status = 'sent';
            $proposal->sent_at = now();
        }
        $proposal->save();

        $this->activity($proposal, $userId, 'proposal_shared', 'Link proposal dibuat', $proposal->shareUrl());
        Lead::whereKey($proposal->lead_id)->whereIn('status', ['new', 'audited', 'qualified', 'proposal_ready'])->update(['status' => 'contacted']);
        $this->scheduleFollowUps($proposal, $userId);

        return $proposal->shareUrl();
    }

    /** Called when someone opens the public link. Internal users (logged in) are not counted. */
    public function recordView(Proposal $proposal, Request $request): void
    {
        if ($request->user()) {
            return;
        }
        $first = $proposal->first_viewed_at === null;
        DB::transaction(function () use ($proposal, $request) {
            $proposal->events()->create(['type' => 'viewed', 'visitor_hash' => $this->visitor($request), 'created_at' => now()]);
            Proposal::whereKey($proposal->id)->update([
                'view_count' => DB::raw('view_count + 1'),
                'first_viewed_at' => $proposal->first_viewed_at ?? now(),
                'last_viewed_at' => now(),
            ]);
        });
        if ($first) {
            $this->activity($proposal, null, 'proposal_viewed', 'Klien membuka proposal untuk pertama kali', $proposal->proposal_number);
        }
    }

    public function respond(Proposal $proposal, Request $request, string $type, ?string $name, ?string $message): void
    {
        $proposal->events()->create([
            'type' => $type, 'visitor_hash' => $this->visitor($request),
            'name' => $name ? Str::limit($name, 120, '') : null, 'message' => $message ? Str::limit($message, 2000, '') : null, 'created_at' => now(),
        ]);

        $update = ['client_response' => $type, 'client_responded_at' => now()];
        if ($type === 'accept' && in_array($proposal->status, ['approved', 'sent'], true)) {
            $update += ['status' => 'accepted', 'accepted_at' => now()];
        }
        if ($type === 'decline' && in_array($proposal->status, ['approved', 'sent'], true)) {
            $update += ['status' => 'rejected', 'rejected_at' => now()];
        }
        $proposal->update($update);

        Lead::whereKey($proposal->lead_id)->whereNotIn('status', ['won', 'lost'])->update(['status' => self::LEAD_STAGE[$type]]);
        $label = ['accept' => 'Klien menyetujui proposal', 'call' => 'Klien minta dijadwalkan call', 'question' => 'Klien mengirim pertanyaan', 'decline' => 'Klien menolak proposal'][$type];
        $this->activity($proposal, null, 'proposal_'.$type, $label, trim(($name ? "{$name}: " : '').($message ?? '')) ?: null);

        // The client answered: the reminders for this proposal are done. A call request gets its own task for today.
        SalesTask::where('lead_id', $proposal->lead_id)->where('type', 'proposal_follow_up')->where('status', 'open')
            ->update(['status' => 'done', 'completed_at' => now()]);
        if (in_array($type, ['call', 'question'], true)) {
            SalesTask::create([
                'lead_id' => $proposal->lead_id, 'workspace_key' => $proposal->lead?->workspace_key ?? 'internal', 'type' => 'client_reply',
                'title' => $type === 'call' ? 'Jadwalkan call dengan klien' : 'Jawab pertanyaan klien', 'description' => $message,
                'due_at' => now(), 'status' => 'open',
            ]);
        }
    }

    /** H+3 and H+7 reminders, once per proposal. */
    public function scheduleFollowUps(Proposal $proposal, ?int $userId): void
    {
        $tag = 'Proposal '.$proposal->proposal_number;
        if (SalesTask::where('lead_id', $proposal->lead_id)->where('type', 'proposal_follow_up')->where('description', 'like', $tag.'%')->exists()) {
            return;
        }
        foreach ([3 => 'Follow-up proposal (hari ke-3)', 7 => 'Follow-up terakhir proposal (hari ke-7)'] as $days => $title) {
            SalesTask::create([
                'lead_id' => $proposal->lead_id, 'workspace_key' => $proposal->lead?->workspace_key ?? 'internal', 'assigned_to' => $userId,
                'type' => 'proposal_follow_up', 'title' => $title,
                'description' => $tag.'. Tanyakan apakah sudah sempat membaca dan tawarkan call singkat.',
                'due_at' => now()->addDays($days)->setTime(9, 0), 'status' => 'open',
            ]);
        }
    }

    private function activity(Proposal $proposal, ?int $userId, string $type, string $title, ?string $description): void
    {
        CrmActivity::create([
            'lead_id' => $proposal->lead_id, 'user_id' => $userId, 'type' => $type, 'title' => $title,
            'description' => $description, 'occurred_at' => now(),
        ]);
    }

    /** Unique-visitor key without keeping the IP address. */
    private function visitor(Request $request): string
    {
        return hash('sha256', $request->ip().'|'.$request->userAgent().'|'.config('app.key'));
    }
}
