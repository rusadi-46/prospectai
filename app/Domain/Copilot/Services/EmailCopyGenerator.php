<?php

namespace App\Domain\Copilot\Services;

use App\Domain\Leads\Models\Lead;
use App\Domain\Outreach\Models\OutreachMessage;
use RuntimeException;

class EmailCopyGenerator
{
    public function __construct(private OpenAiCompatibleCopilot $ai) {}

    public function generate(OutreachMessage $message): array
    {
        $message->loadMissing('campaign', 'campaignRecipient.lead');
        $lead = $message->campaignRecipient?->lead ?? Lead::find($message->lead_id);
        if (! $lead) {
            throw new RuntimeException('Lead for this outreach message was not found.');
        }

        $analysis = method_exists($lead, 'opportunityAnalyses')
            ? $lead->opportunityAnalyses()->latest()->first()
            : null;

        $audit = method_exists($lead, 'audits')
            ? $lead->audits()->latest()->with('findings')->first()
            : null;

        $result = $this->ai->completeJson(
            'You are a careful B2B sales copywriter. Write concise, specific, respectful Indonesian or English copy matching the prospect website language. Never invent facts, results, prices, guarantees, client names, or audit findings. Use only supplied facts. Return JSON with subject and body. Do not add an unsubscribe link; the platform handles compliance text.',
            [
                'business' => $lead->name,
                'website' => $lead->website_url ?? null,
                'existing_subject' => $message->subject,
                'existing_body' => $message->body,
                'opportunity_summary' => $analysis?->summary,
                'audit_findings' => $audit?->findings?->take(5)?->map(fn ($f) => [
                    'title' => $f->title ?? null,
                    'description' => $f->description ?? null,
                    'severity' => $f->severity ?? null,
                ])->values()->all() ?? [],
                'instructions' => 'Personalize using one or two concrete observations. One clear value proposition and one low-friction call to action. Keep it under 140 words.',
            ]
        );

        $subject = trim((string) ($result['subject'] ?? ''));
        $body = trim((string) ($result['body'] ?? ''));
        if ($subject === '' || $body === '') {
            throw new RuntimeException('AI output is missing subject or body.');
        }

        return ['subject' => mb_substr($subject, 0, 250), 'body' => $body];
    }
}
