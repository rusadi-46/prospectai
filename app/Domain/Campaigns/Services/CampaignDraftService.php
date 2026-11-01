<?php

namespace App\Domain\Campaigns\Services;

use App\Domain\AI\Models\OpportunityAnalysis;
use App\Domain\Campaigns\Models\EmailCampaign;
use App\Domain\Campaigns\Models\EmailCampaignRecipient;
use App\Domain\Campaigns\Models\EmailCampaignStep;
use App\Domain\Outreach\Models\OutreachMessage;
use Illuminate\Support\Str;
use RuntimeException;

class CampaignDraftService
{
    public function createFirstDraft(EmailCampaign $campaign, EmailCampaignRecipient $recipient): OutreachMessage
    {
        if ($campaign->status === 'paused' || $campaign->status === 'archived') {
            throw new RuntimeException('Campaign is not active for drafting.');
        }

        $step = $campaign->steps()->where('step_number', 1)->where('is_active', true)->first();
        if (! $step) {
            throw new RuntimeException('Campaign has no active first step.');
        }

        return $this->makeDraft($campaign, $recipient, $step);
    }

    public function createNextDraft(EmailCampaign $campaign, EmailCampaignRecipient $recipient): OutreachMessage
    {
        if ($recipient->replied_at || $recipient->opted_out_at || $recipient->status !== 'active') {
            throw new RuntimeException('Recipient is not eligible for a follow-up.');
        }
        $nextNumber = $recipient->current_step + 1;
        $step = $campaign->steps()->where('step_number', $nextNumber)->where('is_active', true)->first();
        if (! $step) {
            throw new RuntimeException('No further active sequence step exists.');
        }

        if (! $recipient->last_sent_at || now()->lt($recipient->last_sent_at->copy()->addDays($step->delay_days))) {
            throw new RuntimeException('The configured follow-up delay has not elapsed.');
        }

        $existing = OutreachMessage::where('campaign_id', $campaign->id)
            ->where('campaign_recipient_id', $recipient->id)
            ->where('campaign_step_id', $step->id)
            ->whereIn('status', ['draft', 'approved', 'sending', 'sent'])
            ->exists();

        if ($existing) {
            throw new RuntimeException('A message already exists for this recipient and sequence step.');
        }

        return $this->makeDraft($campaign, $recipient, $step);
    }

    private function makeDraft(EmailCampaign $campaign, EmailCampaignRecipient $recipient, EmailCampaignStep $step): OutreachMessage
    {
        $lead = $recipient->lead;
        $analysis = OpportunityAnalysis::where('lead_id', $lead->id)->latest()->first();
        $findings = $lead->audits()->latest()->with('findings')->first()?->findings ?? collect();

        $evidence = $findings->take(4)->map(fn ($f) => $f->title.': '.($f->recommendation ?: $f->description))->implode("\n");
        $opportunity = $analysis?->business_summary ?: 'a few areas of the website may be worth reviewing';

        $replace = [
            '{{business_name}}' => $lead->business_name,
            '{{website_url}}' => $lead->website_url ?: 'your website',
            '{{city}}' => $lead->city ?: '',
            '{{opportunity_summary}}' => Str::limit($opportunity, 500),
            '{{audit_evidence}}' => Str::limit($evidence ?: 'A short review of the public website can help identify practical improvements.', 700),
        ];

        $subject = strtr($step->subject_template, $replace);
        $body = strtr($step->body_template, $replace);
        $body = trim($body)."\n\n".config('prospectai-campaigns.default_opt_out_text');

        return OutreachMessage::create([
            'lead_id' => $lead->id,
            'recipient_email' => $recipient->recipient_email,
            'subject' => $subject,
            'body' => $body,
            'status' => 'draft',
            'workspace_key' => $campaign->workspace_key,
            'campaign_id' => $campaign->id,
            'campaign_step_id' => $step->id,
            'campaign_recipient_id' => $recipient->id,
            'provider_metadata' => [
                'personalization_source' => 'lead_and_saved_audit',
                'opportunity_analysis_id' => $analysis?->id,
                'human_review_required' => true,
            ],
        ]);
    }
}
