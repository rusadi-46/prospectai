<?php

namespace Tests\Feature\WhatsApp;

use App\Domain\Leads\Models\Lead;
use App\Domain\WhatsApp\Models\WaMessage;
use App\Domain\WhatsApp\Services\WaSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WaInvalidNumberTest extends TestCase
{
    use RefreshDatabase;

    private const REASON = 'Nomor tidak valid: tidak terdaftar di WhatsApp';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    private function lead(string $phone = '081200000001'): Lead
    {
        return Lead::create([
            'business_name' => 'Bisnis', 'slug' => 'bisnis-'.Str::random(8), 'source' => 'manual',
            'country' => 'Indonesia', 'phone' => $phone, 'status' => 'new',
        ]);
    }

    private function message(Lead $lead, string $status, string $phone = '6281200000001'): WaMessage
    {
        return WaMessage::create(['lead_id' => $lead->id, 'phone' => $phone, 'message' => 'Halo', 'driver' => 'browser', 'status' => $status]);
    }

    private function assertInvalid(Lead $lead, bool $invalid): void
    {
        $this->actingAs($this->user)->get(route('leads.show', $lead))
            ->assertInertia(fn (Assert $page) => $page->where('whatsapp.invalid', $invalid));
        $this->actingAs($this->user)->get(route('leads.index'))
            ->assertInertia(fn (Assert $page) => $page->where('leads.data.0.wa_invalid', $invalid));
    }

    public function test_extension_report_marks_the_lead_number_invalid(): void
    {
        $settings = app(WaSettings::class);
        $settings->save(['mode' => 'browser']);
        $settings->regenerateBrowserToken();
        $lead = $this->lead();
        $message = $this->message($lead, 'queued');
        $headers = ['X-WA-Token' => $settings->browserToken()];
        $this->getJson(route('api.wa-browser.next'), $headers)->assertJsonPath('job.id', $message->id);

        $this->postJson(route('api.wa-browser.result'), ['id' => $message->id, 'status' => 'no_wa'], $headers)->assertOk();

        $this->assertInvalid($lead, true);
        $this->get(route('leads.show', $lead))->assertInertia(fn (Assert $page) => $page->where('whatsapp.blocked', self::REASON));
        $this->assertSame('new', $lead->fresh()->status);
    }

    public function test_a_later_cancelled_message_does_not_clear_the_invalid_status(): void
    {
        $lead = $this->lead();
        $this->message($lead, 'no_wa');
        $this->message($lead, 'cancelled');

        $this->assertInvalid($lead, true);
        $this->get(route('leads.show', $lead))->assertInertia(fn (Assert $page) => $page->where('whatsapp.blocked', self::REASON));
    }

    public function test_confirming_sent_or_changing_the_number_clears_the_invalid_status(): void
    {
        $lead = $this->lead();
        $message = $this->message($lead, 'no_wa');

        $this->actingAs($this->user)->patch(route('whatsapp.messages.status', $message), ['status' => 'sent']);
        $this->assertInvalid($lead, false);

        $message->update(['status' => 'no_wa']);
        $lead->update(['phone' => '081200000002']);
        $this->assertInvalid($lead, false);
    }

    public function test_an_older_failed_message_cannot_be_retried_to_an_invalid_number(): void
    {
        $settings = app(WaSettings::class);
        $settings->save(['mode' => 'browser']);
        $settings->regenerateBrowserToken();
        $lead = $this->lead();
        $failed = $this->message($lead, 'failed');
        $this->message($lead, 'no_wa');

        $this->actingAs($this->user)->post(route('whatsapp.messages.retry', $failed))->assertSessionHas('error', self::REASON);

        $this->assertSame('failed', $failed->fresh()->status);
    }
}
