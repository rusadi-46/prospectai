<?php

namespace Tests\Feature\WhatsApp;

use App\Domain\Leads\Models\Lead;
use App\Domain\WhatsApp\Jobs\SendWaMessageJob;
use App\Domain\WhatsApp\Models\WaMessage;
use App\Domain\WhatsApp\Models\WaSuppression;
use App\Domain\WhatsApp\Services\WaNumber;
use App\Domain\WhatsApp\Services\WaSettings;
use App\Domain\WhatsApp\Services\WaTemplates;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WaOutreachTest extends TestCase
{
    use RefreshDatabase;

    private const TEXT = 'Halo {nama}, saya {pengirim}.';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['name' => 'Rina']);
        Http::preventStrayRequests();
    }

    private function lead(array $attributes = []): Lead
    {
        static $n = 0;
        $n++;

        return Lead::create($attributes + [
            'business_name' => "Bisnis {$n}", 'slug' => 'bisnis-'.$n.'-'.Str::random(6), 'source' => 'manual',
            'country' => 'Indonesia', 'phone' => '0812'.str_pad((string) $n, 8, '0', STR_PAD_LEFT), 'status' => 'new',
        ]);
    }

    private function mode(string $mode, array $extra = []): void
    {
        $settings = app(WaSettings::class);
        $settings->save(['mode' => $mode, 'url' => $mode === 'gateway' ? 'https://93.184.216.34/send' : ''] + $extra);
        if ($mode === 'browser') {
            $settings->regenerateBrowserToken();
        }
    }

    private function sendBulk(array $leads, string $key = 'perkenalan', string $text = self::TEXT)
    {
        return $this->actingAs($this->user)->post(route('whatsapp.bulk'), [
            'lead_ids' => array_map(fn (Lead $l) => $l->id, $leads), 'template_key' => $key, 'text' => $text,
        ]);
    }

    public function test_guests_cannot_open_or_send(): void
    {
        $this->get(route('whatsapp.index'))->assertRedirect(route('login'));
        $this->postJson(route('whatsapp.messages.store'), [])->assertUnauthorized();
        $this->post(route('whatsapp.bulk'), [])->assertRedirect(route('login'));
    }

    public function test_number_comes_from_website_link_before_phone_and_landlines_are_ignored(): void
    {
        $this->assertSame('628123456789', WaNumber::mobile('0812-345-6789'));
        $this->assertNull(WaNumber::mobile('021 555 0199'));
        $this->assertNull(WaNumber::mobile('0812 3456 7890 / 0813 9876 5432'));

        $lead = $this->lead(['source_metadata' => ['reach' => ['whatsapp' => '6285700000001']]]);
        $this->assertSame(['number' => '6285700000001', 'source' => 'website'], WaNumber::forLead($lead));
        $this->assertNull(WaNumber::forLead($this->lead(['phone' => '021 555 0199'])));
    }

    public function test_manual_single_send_returns_link_and_marks_lead_contacted_only_after_confirmation(): void
    {
        $lead = $this->lead();

        $response = $this->actingAs($this->user)->postJson(route('whatsapp.messages.store'), [
            'lead_id' => $lead->id, 'message' => 'Halo & salam', 'template_key' => 'perkenalan',
        ])->assertCreated();

        $message = WaMessage::sole();
        $this->assertSame('https://wa.me/'.$message->phone.'?text=Halo%20%26%20salam', $response->json('url'));
        $this->assertSame('opened', $message->status);
        $this->assertSame('new', $lead->fresh()->status);

        $this->patch(route('whatsapp.messages.status', $message), ['status' => 'sent']);
        $this->patch(route('whatsapp.messages.status', $message), ['status' => 'sent']);

        $this->assertSame('contacted', $lead->fresh()->status);
        $this->assertSame(1, $lead->activities()->where('type', 'whatsapp_sent')->count());
    }

    public function test_single_send_rejects_unfilled_placeholders(): void
    {
        $this->actingAs($this->user)->postJson(route('whatsapp.messages.store'), ['lead_id' => $this->lead()->id, 'message' => 'Halo, saya dari {perusahaan}'])
            ->assertStatus(422);

        $this->assertSame(0, WaMessage::count());
    }

    public function test_cooldown_blocks_a_second_message_until_marked_not_sent(): void
    {
        $lead = $this->lead();
        $payload = ['lead_id' => $lead->id, 'message' => 'Halo'];
        $this->actingAs($this->user)->postJson(route('whatsapp.messages.store'), $payload)->assertCreated();
        $this->postJson(route('whatsapp.messages.store'), $payload)->assertStatus(422);

        $this->patch(route('whatsapp.messages.status', WaMessage::sole()), ['status' => 'failed']);
        $this->postJson(route('whatsapp.messages.store'), $payload)->assertCreated();
    }

    public function test_do_not_contact_list_blocks_sending_and_cancels_queued_messages(): void
    {
        Queue::fake();
        $this->mode('browser');
        $lead = $this->lead();
        $this->sendBulk([$lead]);
        $phone = WaMessage::sole()->phone;

        $this->post(route('whatsapp.suppressions.store'), ['phone' => '+'.$phone])->assertSessionHas('success');

        $this->assertSame('cancelled', WaMessage::sole()->status);
        $this->postJson(route('whatsapp.messages.store'), ['lead_id' => $lead->id, 'message' => 'Halo'])
            ->assertStatus(422)->assertJsonPath('message', 'Ada di daftar jangan hubungi');
        $this->sendBulk([$lead])->assertSessionHas('error');
        $this->assertSame(1, WaMessage::count());

        $this->delete(route('whatsapp.suppressions.destroy', WaSuppression::sole()));
        $this->assertSame(0, WaSuppression::count());
    }

    public function test_bulk_is_refused_in_manual_mode(): void
    {
        $this->sendBulk([$this->lead()])->assertSessionHas('error');
        $this->assertSame(0, WaMessage::count());
    }

    public function test_bulk_queues_personalised_messages_once_per_number_and_skips_ineligible_leads(): void
    {
        $this->mode('browser');
        $a = $this->lead(['business_name' => 'Toko A']);
        $duplicate = $this->lead(['business_name' => 'Cabang A', 'phone' => $a->phone]);
        $landline = $this->lead(['phone' => '021 555 0199']);
        $closed = $this->lead(['status' => 'lost']);

        $this->sendBulk([$a, $duplicate, $landline, $closed])->assertSessionHas('success', '1 pesan masuk antrean. 3 dilewati.');
        $this->sendBulk([$a])->assertSessionHas('error');

        $message = WaMessage::sole();
        $this->assertSame('Halo Toko A, saya Rina.', $message->message);
        $this->assertSame(['queued', 'browser'], [$message->status, $message->driver]);
    }

    public function test_template_requirements_and_missing_data_are_enforced(): void
    {
        $this->mode('browser');
        $withSite = $this->lead(['website_url' => 'https://contoh.test']);
        $noCity = $this->lead();

        $this->sendBulk([$withSite], 'tanpa_website')->assertSessionHas('error');
        $this->sendBulk([$noCity], 'follow_up')->assertSessionHas('error');
        $this->sendBulk([$noCity], 'perkenalan', 'Halo {nama} di {kota}')->assertSessionHas('error');
        $this->sendBulk([$noCity], 'perkenalan', 'Halo {nma}')->assertSessionHasErrors('text');
        $this->assertSame(0, WaMessage::count());
    }

    public function test_built_in_templates_have_only_known_placeholders_and_an_opt_out(): void
    {
        $templates = app(WaTemplates::class);
        foreach ($templates->all() as $t) {
            $this->assertSame([], $templates->unknownPlaceholders($t['text']), $t['key']);
            $this->assertStringContainsString('STOP', $t['text'], $t['key']);
            $this->assertLessThanOrEqual(WaTemplates::MAX_LENGTH, mb_strlen($t['text']), $t['key']);
        }
    }

    public function test_custom_template_is_saved_shown_and_reset(): void
    {
        $this->actingAs($this->user)->put(route('whatsapp.templates.update', 'perkenalan'), ['text' => 'Hai {nama}, apa kabar?'])->assertRedirect();
        $lead = $this->lead(['business_name' => 'Kedai B']);

        $this->get(route('whatsapp.index'))->assertInertia(fn (Assert $page) => $page
            ->component('WhatsApp/Index', false)
            ->where('rows.0.lead_id', $lead->id)
            ->where('rows.0.message', 'Hai Kedai B, apa kabar?')
            ->where('mode', 'manual'));

        $this->delete(route('whatsapp.templates.reset', 'perkenalan'));
        $this->assertStringContainsString('salam kenal', app(WaTemplates::class)->text('perkenalan'));
        $this->put(route('whatsapp.templates.update', 'tidak_ada'), ['text' => 'Hai {nama}, apa kabar?'])->assertNotFound();
    }

    public function test_lead_page_receives_rendered_templates(): void
    {
        $lead = $this->lead(['business_name' => 'Salon C']);

        $this->actingAs($this->user)->get(route('leads.show', $lead))->assertInertia(fn (Assert $page) => $page
            ->component('Leads/Show', false)
            ->where('whatsapp.mode', 'manual')
            ->where('whatsapp.templates.0.key', 'perkenalan')
            // Nama perusahaan belum diisi, jadi dilaporkan kosong.
            ->where('whatsapp.templates.0.missing', ['perusahaan']));
    }

    public function test_lead_page_hides_templates_whose_claim_would_be_false(): void
    {
        $lead = $this->lead(['website_url' => 'https://contoh.test']);
        $this->actingAs($this->user);
        $keys = fn () => array_column($this->get(route('leads.show', $lead))->inertiaProps('whatsapp.templates'), 'key');

        $this->assertSame(['perkenalan', 'audit', 'proposal'], $keys());

        WaMessage::create(['lead_id' => $lead->id, 'phone' => WaNumber::forLead($lead)['number'], 'message' => 'Halo', 'driver' => 'manual', 'status' => 'sent', 'sent_at' => now()]);
        $this->assertContains('follow_up', $keys());
    }

    public function test_gateway_bulk_spaces_jobs_and_respects_daily_cap(): void
    {
        Queue::fake();
        config(['queue.default' => 'database']);
        $this->mode('gateway', ['daily_cap' => 2, 'gap_min' => 60, 'gap_max' => 60]);

        $this->sendBulk([$this->lead(), $this->lead(), $this->lead()])->assertSessionHas('success', '2 pesan masuk antrean. 1 dilewati.');

        $slots = WaMessage::orderBy('id')->get()->pluck('scheduled_at');
        $this->assertEqualsWithDelta(60, $slots[0]->diffInSeconds($slots[1]), 1);
        Queue::assertPushed(SendWaMessageJob::class, 2);
        $this->sendBulk([$this->lead()])->assertSessionHas('error');
    }

    public function test_gateway_job_sends_once_and_records_the_result(): void
    {
        Queue::fake();
        Http::fake(['93.184.216.34/*' => Http::response(['status' => true])]);
        $this->mode('gateway', ['success_contains' => '"status":true']);
        app(WaSettings::class)->setGatewayToken('rahasia');
        $lead = $this->lead();
        $this->sendBulk([$lead], 'perkenalan', 'Halo "{nama}"');
        $job = new SendWaMessageJob(WaMessage::sole()->id);

        app()->call([$job, 'handle']);
        app()->call([$job, 'handle']);

        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'rahasia')
            && $r['phone'] === WaMessage::sole()->phone && $r['message'] === "Halo \"{$lead->business_name}\"");
        $this->assertSame('sent', WaMessage::sole()->status);
        $this->assertSame('contacted', $lead->fresh()->status);
    }

    public function test_gateway_rejection_is_recorded_and_can_be_retried(): void
    {
        Queue::fake();
        Http::fake(['93.184.216.34/*' => Http::response('nope', 500)]);
        $this->mode('gateway', ['gap_min' => 20, 'gap_max' => 20]);
        $this->sendBulk([$this->lead()]);
        $message = WaMessage::sole();
        app()->call([new SendWaMessageJob($message->id), 'handle']);

        $this->assertSame(['failed', 500], [$message->fresh()->status, $message->fresh()->http_status]);

        $this->post(route('whatsapp.messages.retry', $message))->assertSessionHas('success');
        $this->assertSame('queued', $message->fresh()->status);
        Queue::assertPushed(SendWaMessageJob::class, 2);
    }

    public function test_cancelled_queue_is_not_sent(): void
    {
        Queue::fake();
        $this->mode('gateway');
        $this->sendBulk([$this->lead()]);
        $this->delete(route('whatsapp.queue.cancel'));

        app()->call([new SendWaMessageJob(WaMessage::sole()->id), 'handle']);

        Http::assertNothingSent();
        $this->assertSame('cancelled', WaMessage::sole()->status);
    }

    public function test_queued_message_cannot_be_confirmed_by_hand(): void
    {
        $this->mode('browser');
        $this->sendBulk([$this->lead()]);

        $this->patch(route('whatsapp.messages.status', WaMessage::sole()), ['status' => 'sent'])->assertSessionHas('error');

        $this->assertSame('queued', WaMessage::sole()->status);
    }

    public function test_settings_reject_private_gateway_and_never_expose_or_leak_the_token(): void
    {
        $valid = [
            'mode' => 'gateway', 'cooldown_days' => 14, 'daily_cap' => 30, 'gap_min' => 60, 'gap_max' => 150,
            'url' => 'https://93.184.216.34/send', 'auth_header' => 'Authorization', 'token' => 'rahasia', 'body_type' => 'json',
            'body' => WaSettings::DEFAULT_BODY, 'success_contains' => '', 'timeout' => 15,
        ];
        $this->actingAs($this->user);
        foreach (['http://127.0.0.1/send', 'http://169.254.169.254/latest', 'http://192.168.1.10/send'] as $url) {
            $this->put(route('whatsapp.settings.update'), ['url' => $url] + $valid)->assertSessionHasErrors('url');
        }
        config(['prospectai.whatsapp.allow_private_gateway' => true]);
        $this->put(route('whatsapp.settings.update'), ['url' => 'http://169.254.169.254/latest'] + $valid)->assertSessionHasErrors('url');
        config(['prospectai.whatsapp.allow_private_gateway' => false]);

        $this->put(route('whatsapp.settings.update'), $valid)->assertSessionHasNoErrors();
        $this->assertSame('rahasia', app(WaSettings::class)->gatewayToken());
        $this->assertDatabaseMissing('prospectai_settings', ['value' => json_encode(['value' => 'rahasia'])]);
        $this->get(route('whatsapp.settings'))->assertDontSee('rahasia');

        // Ganti host tanpa mengisi token baru: token lama dihapus.
        $this->put(route('whatsapp.settings.update'), ['url' => 'https://93.184.216.35/send', 'token' => ''] + $valid);
        $this->assertNull(app(WaSettings::class)->gatewayToken());
        $this->assertStringContainsString('Token lama dihapus', (string) session('success'));
    }

    public function test_history_page_lists_messages(): void
    {
        $lead = $this->lead();
        $this->actingAs($this->user)->postJson(route('whatsapp.messages.store'), ['lead_id' => $lead->id, 'message' => 'Halo']);

        $this->get(route('whatsapp.history'))->assertInertia(fn (Assert $page) => $page
            ->component('WhatsApp/History', false)
            ->where('messages.data.0.lead.business_name', $lead->business_name)
            ->where('counts.opened', 1));
    }
}
