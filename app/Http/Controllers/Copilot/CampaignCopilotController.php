<?php

namespace App\Http\Controllers\Copilot;

use App\Domain\Copilot\Services\EmailCopyGenerator;
use App\Domain\Outreach\Models\OutreachMessage;
use App\Domain\Sales\Services\SalesWorkspace;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CampaignCopilotController extends Controller
{
    public function generateDraft(Request $request, int $campaign, int $message, EmailCopyGenerator $generator): RedirectResponse
    {
        $workspaceKey = app(SalesWorkspace::class)->key();
        $outreach = OutreachMessage::query()
            ->where('campaign_id', $campaign)
            ->where('id', $message)
            ->where('workspace_key', $workspaceKey)
            ->firstOrFail();

        abort_unless($outreach->status === 'draft', 409, 'Only draft messages can be regenerated.');
        abort_unless($outreach->approved_at === null && $outreach->sent_at === null, 409, 'Approved or sent messages cannot be changed.');

        $copy = $generator->generate($outreach);
        $outreach->forceFill([
            'subject' => $copy['subject'],
            'body' => $copy['body'],
            'status' => 'draft',
            'approved_by' => null,
            'approved_at' => null,
        ])->save();

        return back()->with('success', 'AI draft generated. Review it before approval.');
    }

    public function analytics(int $campaign)
    {
        $workspaceKey = app(SalesWorkspace::class)->key();
        $campaignModel = DB::table('email_campaigns')
            ->where('id', $campaign)->where('workspace_key', $workspaceKey)->first();
        abort_unless($campaignModel, 404);

        $sent = DB::table('outreach_messages')->where('campaign_id', $campaign)->where('status', 'sent')->count();
        $replies = DB::table('email_campaign_replies')->where('campaign_id', $campaign)->count();
        $positive = DB::table('email_campaign_replies')->where('campaign_id', $campaign)->where('classification', 'interested')->count();
        $optouts = DB::table('email_campaign_replies')->where('campaign_id', $campaign)->where('classification', 'unsubscribe')->count();

        return response()->json([
            'campaign_id' => $campaign,
            'sent' => $sent,
            'replies' => $replies,
            'positive_replies' => $positive,
            'opt_outs' => $optouts,
            'reply_rate' => $sent > 0 ? round(($replies / $sent) * 100, 2) : 0,
            'positive_reply_rate' => $sent > 0 ? round(($positive / $sent) * 100, 2) : 0,
        ]);
    }
}
