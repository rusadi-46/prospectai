<?php

namespace Tests\Feature\WhatsApp;

use App\Domain\Leads\Models\Lead;
use App\Domain\WhatsApp\Jobs\SendWaMessageJob;
use App\Domain\WhatsApp\Models\WaMessage;
use App\Domain\WhatsApp\Services\WaImages;
use App\Domain\WhatsApp\Services\WaSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WaImageTest extends TestCase
{
    use RefreshDatabase;

    /** PNG 1x1 piksel yang sah, agar test tidak bergantung pada ekstensi GD. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['name' => 'Rina']));
    }

    /** Berkas sungguhan: file tiruan Laravel menebak MIME dari nama, sehingga pemeriksaan isi tidak teruji. */
    private function file(string $name, string $content): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'wa');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function png(string $name = 'promo.png'): UploadedFile
    {
        return $this->file($name, (string) base64_decode(self::PNG));
    }

    private function lead(): Lead
    {
        static $n = 0;
        $n++;

        return Lead::create([
            'business_name' => "Usaha {$n}", 'slug' => 'usaha-'.Str::random(8), 'source' => 'manual', 'country' => 'Indonesia',
            'phone' => '0813'.str_pad((string) $n, 8, '0', STR_PAD_LEFT), 'status' => 'new',
        ]);
    }

    private function upload(string $key = 'perkenalan'): string
    {
        $this->post(route('whatsapp.templates.image.store', $key), ['image' => $this->png()])->assertSessionHasNoErrors();

        return (string) app(WaImages::class)->path($key);
    }

    private function uploadAs(string $name): string
    {
        $this->post(route('whatsapp.templates.image.store', 'audit'), ['image' => $this->png($name)])->assertSessionHasNoErrors();

        return (string) app(WaImages::class)->path('audit');
    }

    private function mode(string $mode, array $extra = []): WaSettings
    {
        $settings = app(WaSettings::class);
        $settings->save(['mode' => $mode, 'url' => $mode === 'gateway' ? 'https://93.184.216.34/send' : ''] + $extra);
        if ($mode === 'browser') {
            $settings->regenerateBrowserToken();
        }

        return $settings;
    }

    private function bulk(Lead $lead)
    {
        return $this->post(route('whatsapp.bulk'), ['lead_ids' => [$lead->id], 'template_key' => 'perkenalan', 'text' => 'Halo {nama}']);
    }

    public function test_upload_is_stored_privately_under_a_random_name_and_shown(): void
    {
        $this->lead();
        $path = $this->upload();

        Storage::disk('local')->assertExists($path);
        $this->assertMatchesRegularExpression('~^wa-images/[A-Za-z0-9]{40}\.png$~', $path);
        $this->get(route('whatsapp.index'))->assertInertia(fn (Assert $page) => $page
            ->component('WhatsApp/Index', false)
            ->where('templates.0.image', fn (string $url) => str_contains($url, basename($path)) && str_contains($url, 'signature='))
            ->where('templates.1.image', null));
    }

    public function test_only_small_raster_images_for_known_templates_are_accepted(): void
    {
        $bad = [
            $this->file('x.png', '<?php echo 1;'),
            $this->file('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script/></svg>'),
            $this->file('besar.png', base64_decode(self::PNG).str_repeat('0', 2049 * 1024)),
        ];
        foreach ($bad as $file) {
            $this->post(route('whatsapp.templates.image.store', 'perkenalan'), ['image' => $file])->assertSessionHasErrors('image');
        }
        $this->post(route('whatsapp.templates.image.store', 'tidak_ada'), ['image' => $this->png()])->assertNotFound();
        $this->assertSame([], Storage::disk('local')->allFiles());

        // Ekstensi tersimpan mengikuti isi berkas, bukan nama aslinya.
        $this->assertStringEndsWith('.png', $this->uploadAs('trik.php.jpg'));

        auth()->logout();
        $this->post(route('whatsapp.templates.image.store', 'perkenalan'), ['image' => $this->png()])->assertRedirect(route('login'));
    }

    public function test_image_is_served_only_through_a_valid_unexpired_signed_link(): void
    {
        $path = $this->upload();
        $signed = app(WaImages::class)->signedPath($path);
        auth()->logout();

        $this->get($signed)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/api/wa-media/'.basename($path))->assertForbidden();
        $this->get(str_replace('signature=', 'signature=0', $signed))->assertForbidden();
        $this->travel(25)->hours();
        $this->get($signed)->assertForbidden();
    }

    public function test_replacing_keeps_files_that_messages_still_use(): void
    {
        $this->mode('browser');
        $unused = $this->upload();
        $used = $this->upload();
        Storage::disk('local')->assertMissing($unused);

        $this->bulk($this->lead());
        $this->upload();
        Storage::disk('local')->assertExists($used);

        $current = (string) app(WaImages::class)->path('perkenalan');
        $this->delete(route('whatsapp.templates.image.destroy', 'perkenalan'));
        Storage::disk('local')->assertMissing($current);
        $this->assertNull(app(WaImages::class)->path('perkenalan'));
    }

    public function test_extension_receives_a_downloadable_image_path(): void
    {
        $settings = $this->mode('browser');
        $path = $this->upload();
        $this->bulk($this->lead());
        $this->assertSame($path, WaMessage::sole()->media_path);

        $image = $this->getJson(route('api.wa-browser.next'), ['X-WA-Token' => (string) $settings->browserToken()])
            ->assertOk()->json('job.image_path');

        $this->assertStringStartsWith('/api/wa-media/', $image);
        $this->get($image)->assertOk();
    }

    public function test_manual_mode_does_not_claim_to_attach_the_image(): void
    {
        $this->upload();

        $this->postJson(route('whatsapp.messages.store'), ['lead_id' => $this->lead()->id, 'message' => 'Halo', 'template_key' => 'perkenalan'])->assertCreated();

        $this->assertNull(WaMessage::sole()->media_path);
    }

    public function test_gateway_without_image_support_refuses_instead_of_sending_text_only(): void
    {
        Queue::fake();
        $this->mode('gateway');
        $this->upload();
        $lead = $this->lead();

        $this->bulk($lead)->assertSessionHas('error');
        $this->postJson(route('whatsapp.messages.store'), ['lead_id' => $lead->id, 'message' => 'Halo', 'template_key' => 'perkenalan'])->assertStatus(422);

        $this->assertSame(0, WaMessage::count());
        Queue::assertNothingPushed();
    }

    public function test_gateway_sends_the_image_to_the_image_endpoint(): void
    {
        Queue::fake();
        Http::fake(['93.184.216.34/*' => Http::response('ok')]);
        $this->mode('gateway', [
            'image_url' => 'https://93.184.216.34/send-image',
            'image_body' => '{"to": "{phone}", "file": "{image_url}", "type": "{image_mime}", "caption": "{message}"}',
        ]);
        $path = $this->upload();
        $this->bulk($this->lead());

        app()->call([new SendWaMessageJob(WaMessage::sole()->id), 'handle']);

        Http::assertSent(fn ($r) => $r->url() === 'https://93.184.216.34/send-image' && $r['type'] === 'image/png'
            && str_contains($r['file'], basename($path)) && str_contains($r['file'], 'signature=') && str_starts_with($r['caption'], 'Halo '));
        $this->assertSame('sent', WaMessage::sole()->status);
    }

    public function test_job_fails_without_sending_when_the_file_is_gone(): void
    {
        Queue::fake();
        $this->mode('gateway', ['image_body' => '{"file": "{image_url}", "caption": "{message}"}']);
        $path = $this->upload();
        $this->bulk($this->lead());
        Storage::disk('local')->delete($path);

        app()->call([new SendWaMessageJob(WaMessage::sole()->id), 'handle']);

        Http::assertNothingSent();
        $this->assertSame('failed', WaMessage::sole()->status);
        $this->post(route('whatsapp.messages.retry', WaMessage::sole()))->assertSessionHas('error');
    }

    public function test_image_gateway_settings_are_validated_and_protect_the_token(): void
    {
        $valid = [
            'mode' => 'gateway', 'cooldown_days' => 14, 'daily_cap' => 30, 'gap_min' => 60, 'gap_max' => 150,
            'url' => 'https://93.184.216.34/send', 'auth_header' => 'Authorization', 'token' => 'rahasia', 'body_type' => 'json',
            'body' => WaSettings::DEFAULT_BODY, 'success_contains' => '', 'timeout' => 15,
            'image_url' => '', 'image_body' => '{"file": "{image_url}", "caption": "{message}"}',
        ];

        $this->put(route('whatsapp.settings.update'), ['image_url' => 'http://127.0.0.1/x'] + $valid)->assertSessionHasErrors('image_url');
        $this->put(route('whatsapp.settings.update'), ['image_body' => '{"caption": "{message}"}'] + $valid)->assertSessionHasErrors('image_body');
        $this->put(route('whatsapp.settings.update'), $valid)->assertSessionHasNoErrors();
        $this->assertSame('rahasia', app(WaSettings::class)->gatewayToken());

        // Host baru untuk URL gambar tidak boleh menerima token lama.
        $this->put(route('whatsapp.settings.update'), ['image_url' => 'https://93.184.216.35/img', 'token' => ''] + $valid);
        $this->assertNull(app(WaSettings::class)->gatewayToken());
    }
}
