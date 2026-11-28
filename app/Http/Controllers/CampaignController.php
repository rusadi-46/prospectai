<?php

namespace App\Http\Controllers;

use App\Domain\Campaigns\Jobs\SendApprovedCampaignMessageJob;
use App\Domain\Campaigns\Models\EmailCampaign;
use App\Domain\Campaigns\Models\EmailCampaignRecipient;
use App\Domain\Campaigns\Models\EmailCampaignReply;
use App\Domain\Campaigns\Models\EmailCampaignStep;
use App\Domain\Campaigns\Services\CampaignDraftService;
use App\Domain\Campaigns\Services\ReplyClassifier;
use App\Domain\Leads\Models\Lead;
use App\Domain\Outreach\Models\OutreachMessage;
use App\Domain\Sales\Services\SalesWorkspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CampaignController extends Controller
{
    public function index(Request $request, SalesWorkspace $workspace)
    {
        $key = $workspace->key($request);
        $campaigns = EmailCampaign::where('workspace_key', $key)->withCount('recipients')->latest()->get();

        return Inertia::render('Campaigns/Index', [
            'campaigns' => $campaigns,
            'stats' => [
                'campaigns' => $campaigns->count(),
                'active' => $campaigns->where('status', 'active')->count(),
                'drafts' => $campaigns->where('status', 'draft')->count(),
                'sent' => OutreachMessage::where('workspace_key', $key)->where('status', 'sent')->count(),
                'pending_approval' => OutreachMessage::where('workspace_key', $key)->where('status', 'draft')->count(),
            ],
        ]);
    }

    public function store(Request $request, SalesWorkspace $workspace)
    {
        $key = $workspace->key($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:2000'],
            'sender_name' => ['nullable', 'string', 'max:180'],
            'sender_email' => ['nullable', 'email', 'max:180'],
            'reply_to' => ['nullable', 'email', 'max:180'],
            'steps' => ['required', 'array', 'min:1', 'max:5'],
            'steps.*.delay_days' => ['required', 'integer', 'min:0', 'max:90'],
            'steps.*.subject_template' => ['required', 'string', 'max:180'],
            'steps.*.body_template' => ['required', 'string', 'max:10000'],
        ]);

        $campaign = DB::transaction(function () use ($data, $key, $request) {
            $campaign = EmailCampaign::create([
                'workspace_key' => $key,
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'status' => 'draft',
                'sender_name' => $data['sender_name'] ?? null,
                'sender_email' => $data['sender_email'] ?? null,
                'reply_to' => $data['reply_to'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            foreach ($data['steps'] as $index => $step) {
                EmailCampaignStep::create([
                    'campaign_id' => $campaign->id,
                    'step_number' => $index + 1,
                    'delay_days' => $step['delay_days'],
                    'subject_template' => $step['subject_template'],
                    'body_template' => $step['body_template'],
                    'is_active' => true,
                ]);
            }

            return $campaign;
        });

        return redirect()->route('campaigns.show', $campaign)->with('success', 'Campaign draft created. No email has been sent.');
    }

    public function show(Request $request, SalesWorkspace $workspace, EmailCampaign $campaign)
    {
        $this->assertWorkspace($campaign, $workspace, $request);
        $campaign->load(['steps', 'recipients.lead']);
        $messages = OutreachMessage::where('campaign_id', $campaign->id)
            ->where('workspace_key', $campaign->workspace_key)
            ->with('campaignRecipient.lead')
            ->latest()->get();

        return Inertia::render('Campaigns/Show', [
            'campaign' => $campaign,
            'messages' => $messages,
            'leads' => Lead::where('workspace_key', $campaign->workspace_key)
                ->whereNotNull('email')->orderBy('business_name')->limit(500)
                ->get(['id', 'business_name', 'email', 'website_url', 'city']),
            'replies' => EmailCampaignReply::where('campaign_id', $campaign->id)->latest()->get(),
        ]);
    }

    public function addRecipients(Request $request, SalesWorkspace $workspace, EmailCampaign $campaign, CampaignDraftService $drafts)
    {
        $this->assertWorkspace($campaign, $workspace, $request);
        abort_unless(in_array($campaign->status, ['draft', 'active'], true), 422, 'Campaign cannot accept recipients in its current state.');

        $data = $request->validate([
            'lead_ids' => ['required', 'array', 'min:1', 'max:'.config('prospectai-campaigns.max_recipients_per_campaign', 250)],
            'lead_ids.*' => ['required', 'integer', 'distinct', Rule::exists('leads', 'id')->where('workspace_key', $campaign->workspace_key)],
        ]);

        $created = 0;
        foreach ($data['lead_ids'] as $leadId) {
            $lead = Lead::where('workspace_key', $campaign->workspace_key)->findOrFail($leadId);
            $email = $lead->email ?: $lead->contacts()->where('is_primary', true)->value('email');
            if (! $email || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }

            $recipient = EmailCampaignRecipient::firstOrCreate(
                ['campaign_id' => $campaign->id, 'lead_id' => $lead->id],
                ['workspace_key' => $campaign->workspace_key, 'recipient_email' => mb_strtolower($email), 'status' => 'active']
            );

            if ($recipient->wasRecentlyCreated) {
                $drafts->createFirstDraft($campaign, $recipient);
                $created++;
            }
        }

        return back()->with('success', "{$created} recipient drafts created. Review and approve each email before sending.");
    }

    public function approve(Request $request, SalesWorkspace $workspace, EmailCampaign $campaign, OutreachMessage $message)
    {
        $this->assertWorkspace($campaign, $workspace, $request);
        abort_unless($message->campaign_id === $campaign->id && $message->workspace_key === $campaign->workspace_key, 404);
        abort_unless($campaign->status === 'active', 422, 'Activate the campaign before approving messages.');
        abort_unless($message->status === 'draft', 422, 'Only draft messages can be approved.');

        $message->update([
            'status' => 'approved',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        SendApprovedCampaignMessageJob::dispatch($message->id)
            ->onQueue(config('prospectai-campaigns.queue', 'campaigns'));

        return back()->with('success', 'Message approved and queued. No other campaign messages were approved.');
    }

    public function reject(Request $request, SalesWorkspace $workspace, EmailCampaign $campaign, OutreachMessage $message)
    {
        $this->assertWorkspace($campaign, $workspace, $request);
        abort_unless($message->campaign_id === $campaign->id && $message->workspace_key === $campaign->workspace_key, 404);
        abort_unless($message->status === 'draft', 422, 'Only draft messages can be rejected.');

        $message->update(['status' => 'rejected', 'rejected_at' => now()]);

        return back()->with('success', 'Draft rejected.');
    }

    public function nextDraft(Request $request, SalesWorkspace $workspace, EmailCampaign $campaign, EmailCampaignRecipient $recipient, CampaignDraftService $drafts)
    {
        $this->assertWorkspace($campaign, $workspace, $request);
        abort_unless($recipient->campaign_id === $campaign->id && $recipient->workspace_key === $campaign->workspace_key, 404);
        $drafts->createNextDraft($campaign, $recipient);

        return back()->with('success', 'Follow-up draft created. It still requires individual human approval.');
    }

    public function logReply(Request $request, SalesWorkspace $workspace, EmailCampaign $campaign, ReplyClassifier $classifier)
    {
        $this->assertWorkspace($campaign, $workspace, $request);
        $data = $request->validate([
            'recipient_id' => ['required', 'integer', Rule::exists('email_campaign_recipients', 'id')->where('campaign_id', $campaign->id)],
            'from_email' => ['required', 'email', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:20000'],
            'received_at' => ['nullable', 'date'],
        ]);

        $recipient = EmailCampaignRecipient::where('campaign_id', $campaign->id)->findOrFail($data['recipient_id']);
        $classification = $classifier->classify($data['subject'] ?? '', $data['body']);

        DB::transaction(function () use ($data, $recipient, $campaign, $classification, $request) {
            EmailCampaignReply::create([
                'campaign_id' => $campaign->id,
                'recipient_id' => $recipient->id,
                'lead_id' => $recipient->lead_id,
                'workspace_key' => $campaign->workspace_key,
                'from_email' => mb_strtolower($data['from_email']),
                'subject' => $data['subject'] ?? null,
                'body' => $data['body'],
                'classification' => $classification,
                'classification_method' => 'rules',
                'logged_by' => $request->user()->id,
                'received_at' => $data['received_at'] ?? now(),
            ]);

            $recipient->update([
                'status' => in_array($classification, ['unsubscribe', 'not_interested'], true) ? 'stopped' : $recipient->status,
                'replied_at' => now(),
                'opted_out_at' => $classification === 'unsubscribe' ? now() : $recipient->opted_out_at,
            ]);

            if ($classification === 'unsubscribe') {
                DB::table('email_suppressions')->updateOrInsert(
                    ['email' => mb_strtolower($recipient->recipient_email)],
                    ['reason' => 'campaign_unsubscribe', 'suppressed_at' => now(), 'created_at' => now(), 'updated_at' => now()]
                );
            }

            DB::table('crm_activities')->insert([
                'lead_id' => $recipient->lead_id,
                'user_id' => $request->user()->id,
                'type' => 'campaign_reply',
                'title' => 'Campaign reply: '.str_replace('_', ' ', $classification),
                'description' => $data['subject'] ?? null,
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return back()->with('success', 'Reply logged and classified as '.str_replace('_', ' ', $classification).'.');
    }

    public function pause(Request $request, SalesWorkspace $workspace, EmailCampaign $campaign)
    {
        $this->assertWorkspace($campaign, $workspace, $request);
        $campaign->update(['status' => 'paused', 'paused_at' => now()]);

        return back()->with('success', 'Campaign paused.');
    }

    public function resume(Request $request, SalesWorkspace $workspace, EmailCampaign $campaign)
    {
        $this->assertWorkspace($campaign, $workspace, $request);
        abort_unless(in_array($campaign->status, ['draft', 'paused'], true), 422, 'Only draft or paused campaigns can be activated.');
        $campaign->update(['status' => 'active', 'paused_at' => null, 'started_at' => $campaign->started_at ?? now()]);

        return back()->with('success', 'Campaign activated. Messages still require individual approval.');
    }

    /** Only a campaign that never sent anything can be removed; its unsent drafts go with it. */
    public function destroy(Request $request, SalesWorkspace $workspace, EmailCampaign $campaign)
    {
        $this->assertWorkspace($campaign, $workspace, $request);
        $sent = OutreachMessage::where('campaign_id', $campaign->id)->whereIn('status', ['sent', 'sending'])->exists();
        if ($sent || ! in_array($campaign->status, ['draft', 'paused'], true)) {
            return back()->with('error', 'Hanya kampanye draf/dijeda yang belum mengirim email yang bisa dihapus.');
        }
        DB::transaction(function () use ($campaign) {
            // FK would orphan these as standalone emails; they belong to this campaign, so remove them with it.
            OutreachMessage::where('campaign_id', $campaign->id)->delete();
            $campaign->delete();
        });

        return redirect()->route('campaigns.index')->with('success', 'Kampanye dihapus.');
    }

    private function assertWorkspace(EmailCampaign $campaign, SalesWorkspace $workspace, Request $request): void
    {
        abort_unless($campaign->workspace_key === $workspace->key($request), 404);
    }
}
