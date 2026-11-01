<?php

namespace Tests\Feature;

use App\Domain\Leads\Models\Lead;
use App\Domain\Outreach\Models\OutreachMessage;
use App\Domain\Outreach\Services\ApprovedEmailSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class OutreachApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_cannot_be_sent_without_approval(): void
    {
        Mail::fake();
        $lead = Lead::create(['business_name' => 'Example', 'slug' => 'example-abc12', 'source' => 'manual', 'country' => 'Indonesia']);
        $message = OutreachMessage::create(['lead_id' => $lead->id, 'recipient_email' => 'hello@example.com', 'subject' => 'Hello', 'body' => 'Test', 'status' => 'draft']);
        $this->expectException(RuntimeException::class);
        app(ApprovedEmailSender::class)->send($message);
        Mail::assertNothingSent();
    }
}
