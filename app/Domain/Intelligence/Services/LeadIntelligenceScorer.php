<?php

namespace App\Domain\Intelligence\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class LeadIntelligenceScorer
{
    public function score(int $leadId, string $workspaceKey): array
    {
        $lead = DB::table('leads')
            ->where('id', $leadId)
            ->where('workspace_key', $workspaceKey)
            ->first();

        if (! $lead) {
            abort(404, 'Lead not found in this workspace.');
        }

        $breakdown = [];
        $evidence = [];
        $score = 0;

        $auditCount = Schema::hasTable('website_audits')
            ? DB::table('website_audits')->where('lead_id', $leadId)->count() : 0;
        if ($auditCount > 0) {
            $score += 20;
            $breakdown['website_audit'] = 20;
            $evidence[] = ['code' => 'audit_available', 'detail' => 'Website audit data exists.'];
        }

        $analysisCount = Schema::hasTable('opportunity_analyses')
            ? DB::table('opportunity_analyses')->where('lead_id', $leadId)->count() : 0;
        if ($analysisCount > 0) {
            $score += 20;
            $breakdown['opportunity_analysis'] = 20;
            $evidence[] = ['code' => 'analysis_available', 'detail' => 'Opportunity analysis exists.'];
        }

        if (Schema::hasTable('sales_deals')) {
            $deal = DB::table('sales_deals')->where('lead_id', $leadId)->where('workspace_key', $workspaceKey)->first();
            if ($deal) {
                $score += 20;
                $breakdown['sales_deal'] = 20;
                $evidence[] = ['code' => 'deal_created', 'detail' => 'A sales deal is already tracked.', 'stage' => $deal->stage];
                if (in_array($deal->stage, ['proposal', 'negotiation'], true)) {
                    $score += 10;
                    $breakdown['late_stage'] = 10;
                }
            }
        }

        if (Schema::hasTable('proposals')) {
            $proposalCount = DB::table('proposals')->where('lead_id', $leadId)->count();
            if ($proposalCount > 0) {
                $score += 15;
                $breakdown['proposal'] = 15;
                $evidence[] = ['code' => 'proposal_exists', 'detail' => 'At least one proposal exists.'];
            }
        }

        if (Schema::hasTable('email_campaign_replies')) {
            $replyCount = DB::table('email_campaign_replies')->where('lead_id', $leadId)->count();
            if ($replyCount > 0) {
                $score += 15;
                $breakdown['reply'] = 15;
                $evidence[] = ['code' => 'reply_received', 'detail' => 'The prospect has replied.'];
            }
        }

        $score = min(100, $score);
        $band = $score >= 70 ? 'hot' : ($score >= 45 ? 'warm' : ($score >= 20 ? 'nurture' : 'low'));
        $action = match ($band) {
            'hot' => 'contact_personally',
            'warm' => 'schedule_follow_up',
            'nurture' => 'complete_research',
            default => 'verify_business_data',
        };

        $row = [
            'lead_id' => $leadId,
            'workspace_key' => $workspaceKey,
            'score' => $score,
            'priority_band' => $band,
            'recommended_action' => $action,
            'score_breakdown' => json_encode($breakdown),
            'evidence' => json_encode($evidence),
            'scored_at' => now(),
            'updated_at' => now(),
        ];

        DB::table('lead_intelligence_scores')->updateOrInsert(
            ['lead_id' => $leadId, 'workspace_key' => $workspaceKey],
            $row + ['created_at' => now()]
        );

        return [
            'lead_id' => $leadId,
            'score' => $score,
            'priority_band' => $band,
            'recommended_action' => $action,
            'score_breakdown' => $breakdown,
            'evidence' => $evidence,
        ];
    }
}
