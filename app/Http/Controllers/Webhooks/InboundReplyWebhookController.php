<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\Campaigns\Models\EmailCampaign;
use App\Domain\Campaigns\Models\EmailCampaignRecipient;
use App\Domain\Copilot\Services\InboundReplyIntelligence;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class InboundReplyWebhookController extends Controller
{
    public function __invoke(Request $request, InboundReplyIntelligence $intelligence)
    {
        $raw = $request->getContent();
        $secret = (string) config('prospectai-copilot.inbound.secret');
        $maxBytes = max(1, (int) config('prospectai-copilot.inbound.max_body_kb')) * 1024;

        if ($secret === '') {
            return response()->json(['message' => 'Webhook is not configured.'], 503);
        }
        if (strlen($raw) > $maxBytes) {
            return response()->json(['message' => 'Payload too large.'], 413);
        }

        $provided = (string) $request->header('X-ProspectAI-Signature');
        $expected = hash_hmac('sha256', $raw, $secret);
        if ($provided === '' || ! hash_equals($expected, $provided)) {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $data = json_decode($raw, true);
        if (! is_array($data)) {
            return response()->json(['message' => 'Invalid JSON.'], 422);
        }

        foreach (['provider_message_id', 'campaign_id', 'from_email', 'body_text'] as $field) {
            if (! isset($data[$field]) || $data[$field] === '') {
                return response()->json(['message' => "Missing field: {$field}"], 422);
            }
        }

        $providerMessageId = mb_substr((string) $data['provider_message_id'], 0, 255);
        if (DB::table('email_campaign_replies')->where('provider_message_id', $providerMessageId)->exists()) {
            return response()->json(['status' => 'duplicate'], Response::HTTP_OK);
        }

        $campaign = EmailCampaign::query()->find($data['campaign_id']);
        if (! $campaign) {
            return response()->json(['message' => 'Campaign not found.'], 404);
        }

        $email = mb_strtolower(trim((string) $data['from_email']));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['message' => 'Invalid sender email.'], 422);
        }

        // Phase 4 schema requires recipient_id and calls the address recipient_email.
        // Reject unknown senders rather than inserting a reply that cannot satisfy the FK.
        $recipient = EmailCampaignRecipient::query()
            ->where('campaign_id', $campaign->id)
            ->whereRaw('LOWER(recipient_email) = ?', [$email])
            ->first();

        if (! $recipient) {
            return response()->json(['message' => 'Sender is not a recipient of this campaign.'], 404);
        }

        if ($recipient->workspace_key !== $campaign->workspace_key) {
            return response()->json(['message' => 'Campaign recipient workspace mismatch.'], 409);
        }

        $classification = $intelligence->classify(
            mb_substr((string) ($data['subject'] ?? ''), 0, 500),
            mb_substr((string) $data['body_text'], 0, 12000)
        );

        DB::transaction(function () use ($campaign, $recipient, $data, $email, $classification, $providerMessageId) {
            // Re-check idempotency inside the transaction to narrow concurrent duplicate delivery.
            if (DB::table('email_campaign_replies')->where('provider_message_id', $providerMessageId)->exists()) {
                return;
            }

            DB::table('email_campaign_replies')->insert([
                'campaign_id' => $campaign->id,
                'recipient_id' => $recipient->id,
                'lead_id' => $recipient->lead_id,
                'workspace_key' => $campaign->workspace_key,
                'provider_message_id' => $providerMessageId,
                'from_email' => $email,
                'subject' => mb_substr((string) ($data['subject'] ?? ''), 0, 500),
                'body' => mb_substr((string) $data['body_text'], 0, 20000),
                'classification' => $classification['category'],
                'classification_method' => 'ai',
                'ai_summary' => $classification['summary'],
                'ai_suggested_action' => $classification['suggested_action'],
                'ai_confidence' => $classification['confidence'],
                'received_at' => isset($data['received_at']) ? $data['received_at'] : now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $recipient->forceFill(['replied_at' => now()]);
            if (in_array($classification['category'], ['unsubscribe', 'not_interested'], true)) {
                $recipient->status = 'stopped';
            }
            if ($classification['category'] === 'unsubscribe') {
                $recipient->opted_out_at = now();
                DB::table('email_suppressions')->updateOrInsert(
                    ['email' => $email],
                    ['reason' => 'Inbound unsubscribe', 'suppressed_at' => now(), 'created_at' => now(), 'updated_at' => now()]
                );
            }
            $recipient->save();

            DB::table('crm_activities')->insert([
                'lead_id' => $recipient->lead_id,
                'user_id' => null,
                'type' => 'campaign_reply_received',
                'title' => 'Inbound campaign reply: '.str_replace('_', ' ', $classification['category']),
                'description' => mb_substr((string) ($data['subject'] ?? ''), 0, 1000),
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return response()->json(['status' => 'processed', 'classification' => $classification], Response::HTTP_ACCEPTED);
    }
}
