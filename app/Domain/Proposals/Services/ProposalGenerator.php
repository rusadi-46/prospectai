<?php

namespace App\Domain\Proposals\Services;

use App\Domain\Leads\Models\Lead;
use App\Domain\Proposals\Models\Proposal;
use Illuminate\Support\Facades\DB;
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

    /** Draft built entirely from stored evidence by the bilingual template (no AI). */
    public function fromTemplate(Lead $lead, string $locale = 'id', ?string $sender = null): Proposal
    {
        $built = app(ProposalTemplateBuilder::class)->build($lead, $locale);
        $built['content']['sender'] = $sender;

        return $this->fromBuilt($lead, $built);
    }

    /** Ready-to-send offer letter: template evidence and prices, narrative written by Claude (ProposalAiWriter). */
    public function fromAi(Lead $lead, string $locale = 'id', ?string $sender = null): Proposal
    {
        return $this->fromBuilt($lead, app(ProposalAiWriter::class)->build($lead, $locale, $sender));
    }

    private function fromBuilt(Lead $lead, array $built): Proposal
    {
        return DB::transaction(function () use ($lead, $built) {
            $proposal = Proposal::create([
                'lead_id' => $lead->id,
                'proposal_number' => 'PA-'.now()->format('Ymd').'-'.Str::upper(Str::random(5)),
                'title' => $built['title'],
                'content' => $built['content'],
                'scope_of_work' => $built['scope_of_work'],
                'timeline' => $built['timeline'],
                'notes' => $built['notes'],
                'currency' => 'IDR',
                'status' => 'draft',
                ...$built['totals'],
            ]);
            $this->writeItems($proposal, $built['items']);

            return $proposal;
        });
    }

    /** Replace a DRAFT's text and price lines with a fresh template (used to switch language or start over). */
    public function reapplyTemplate(Proposal $proposal, string $locale): Proposal
    {
        $built = app(ProposalTemplateBuilder::class)->build($proposal->lead, $locale);

        return DB::transaction(function () use ($proposal, $built) {
            $proposal->update([
                'title' => $built['title'], 'content' => $built['content'], 'scope_of_work' => $built['scope_of_work'],
                'timeline' => $built['timeline'], 'notes' => $built['notes'], ...$built['totals'],
            ]);
            $proposal->items()->delete();
            $this->writeItems($proposal, $built['items']);

            return $proposal->fresh('items');
        });
    }

    private function writeItems(Proposal $proposal, array $items): void
    {
        foreach ($items as $item) {
            $proposal->items()->create($item + ['subtotal' => round($item['quantity'] * $item['unit_price'], 2)]);
        }
    }
}
