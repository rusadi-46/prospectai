<?php

namespace App\Domain\Campaigns\Services;

use App\Domain\Outreach\Models\OutreachMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

class ApprovedCampaignSender
{
    public function send(OutreachMessage $message): void
    {
        $claimed = DB::transaction(function () use ($message) {
            $locked = OutreachMessage::whereKey($message->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'approved' || ! $locked->approved_at) {
                throw new RuntimeException('Message must be explicitly approved before sending.');
            }
            if ($locked->sent_at || $locked->sending_at) {
                throw new RuntimeException('Message is already sent or in an uncertain sending state.');
            }

            $campaign = $locked->campaign;
            if (! $campaign || $campaign->status !== 'active') {
                throw new RuntimeException('Campaign is not active.');
            }

            $recipient = $locked->campaignRecipient;
            if (! $recipient || $recipient->status !== 'active' || $recipient->replied_at || $recipient->opted_out_at) {
                throw new RuntimeException('Recipient is not eligible for sending.');
            }

            $suppressed = DB::table('email_suppressions')
                ->whereRaw('LOWER(email) = ?', [mb_strtolower($locked->recipient_email)])
                ->exists();

            if ($suppressed) {
                throw new RuntimeException('Recipient is on the suppression list.');
            }

            $locked->update(['status' => 'sending', 'sending_at' => now(), 'last_error' => null]);

            return $locked->fresh(['campaignRecipient', 'campaignStep', 'campaign']);
        });

        try {
            Mail::raw($claimed->body, function ($mail) use ($claimed) {
                $mail->to($claimed->recipient_email)->subject($claimed->subject);
            });
        } catch (Throwable $e) {
            OutreachMessage::whereKey($claimed->id)->update([
                'status' => 'failed',
                'last_error' => mb_substr($e->getMessage(), 0, 4000),
            ]);
            throw $e;
        }

        DB::transaction(function () use ($claimed) {
            $locked = OutreachMessage::whereKey($claimed->id)->lockForUpdate()->firstOrFail();
            $locked->update(['status' => 'sent', 'sent_at' => now(), 'last_error' => null]);

            $recipient = $locked->campaignRecipient;
            if ($recipient) {
                $recipient->update([
                    'last_sent_at' => now(),
                    'current_step' => $locked->campaignStep?->step_number ?? $recipient->current_step,
                ]);
            }

            DB::table('crm_activities')->insert([
                'lead_id' => $locked->lead_id,
                'user_id' => $locked->approved_by,
                'type' => 'campaign_email_sent',
                'title' => 'Approved campaign email sent',
                'description' => $locked->subject,
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }
}
