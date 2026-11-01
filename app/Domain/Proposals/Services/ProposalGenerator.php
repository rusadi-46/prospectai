<?php

namespace App\Domain\Proposals\Services;

use App\Domain\Leads\Models\Lead;
use App\Domain\Proposals\Models\Proposal;
use Illuminate\Support\Str;

class ProposalGenerator
{
    public function generate(Lead $lead, array $analysis): Proposal
    {
        $services = collect($analysis['recommended_services'] ?? [])
            ->filter(fn ($value) => is_string($value) && trim($value) !== '')
            ->values()->all();

        $content = [
            'executive_summary' => $analysis['business_summary'] ?? 'A digital improvement opportunity assessment based on publicly observable information.',
            'current_assessment' => $analysis['identified_issues'] ?? [],
            'opportunities' => $analysis['opportunities'] ?? [],
            'recommended_services' => $services,
            'scope' => [],
            'timeline' => 'To be confirmed after discovery meeting.',
            'investment_note' => 'Commercial scope, timeline and investment require human review and confirmation.',
            'assumptions' => ['This proposal is based on publicly accessible information and requires client validation.'],
        ];

        return Proposal::create([
            'lead_id' => $lead->id,
            'proposal_number' => 'PA-'.now()->format('Ymd').'-'.Str::upper(Str::random(5)),
            'title' => 'Digital Growth Proposal — '.$lead->business_name,
            'content' => $content,
            'total_amount' => 0,
            'currency' => 'IDR',
            'status' => 'draft',
        ]);
    }
}
