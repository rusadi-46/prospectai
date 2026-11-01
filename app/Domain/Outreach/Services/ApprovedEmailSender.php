<?php

namespace App\Domain\Outreach\Services;

use App\Domain\Outreach\Models\OutreachMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * Sends a single, explicitly approved message.
 *
 * The message is claimed under a row lock and moved to `sending` before the mail transport is
 * called, so two concurrent requests cannot both send it. A message left in `sending` after a
 * crash is treated as an uncertain state and is never retried automatically.
 */
class ApprovedEmailSender
{
    public function send(OutreachMessage $message): void
    {
        $claimed = DB::transaction(function () use ($message) {
            $locked = OutreachMessage::whereKey($message->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'approved' || ! $locked->approved_at) {
                throw new RuntimeException('Email must be explicitly approved before sending.');
            }
            if ($locked->sent_at || $locked->sending_at) {
                throw new RuntimeException('Message is already sent or in an uncertain sending state.');
            }

            $suppressed = DB::table('email_suppressions')
                ->whereRaw('LOWER(email) = ?', [mb_strtolower($locked->recipient_email)])
                ->exists();
            if ($suppressed) {
                throw new RuntimeException('Recipient is on the suppression list.');
            }

            $locked->update(['status' => 'sending', 'sending_at' => now(), 'last_error' => null]);

            return $locked->fresh();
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

        OutreachMessage::whereKey($claimed->id)->update(['status' => 'sent', 'sent_at' => now(), 'last_error' => null]);
    }
}
