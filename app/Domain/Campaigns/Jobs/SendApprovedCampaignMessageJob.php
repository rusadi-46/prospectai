<?php

namespace App\Domain\Campaigns\Jobs;

use App\Domain\Campaigns\Services\ApprovedCampaignSender;
use App\Domain\Outreach\Models\OutreachMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendApprovedCampaignMessageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public int $messageId) {}

    public function handle(ApprovedCampaignSender $sender): void
    {
        $message = OutreachMessage::findOrFail($this->messageId);
        $sender->send($message);
    }
}
