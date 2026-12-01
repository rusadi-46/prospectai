<?php

namespace Tests\Feature\WhatsApp;

use App\Domain\Leads\Models\Lead;
use App\Domain\WhatsApp\Models\WaMessage;
use App\Domain\WhatsApp\Models\WaSuppression;
use App\Domain\WhatsApp\Services\WaExtensionPackage;
use App\Domain\WhatsApp\Services\WaSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class WaBrowserApiTest extends TestCase
{
    use RefreshDatabase;

    private WaSettings $settings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings = app(WaSettings::class);
        $this->settings->save(['mode' => 'browser', 'daily_cap' => 10, 'gap_min' => 60, 'gap_max' => 60]);
        $this->settings->regenerateBrowserToken();
    }

    private function queued(string $phone = '628120000001'): WaMessage
    {
        $lead = Lead::create(['business_name' => 'Bisnis', 'slug' => 'bisnis-'.Str::random(8), 'source' => 'manual', 'country' => 'Indonesia', 'status' => 'new']);

        return WaMessage::create(['lead_id' => $lead->id, 'phone' => $phone, 'message' => 'Halo', 'driver' => 'browser', 'status' => 'queued']);
    }

    private function headers(): array
    {
        return ['X-WA-Token' => (string) $this->settings->browserToken()];
    }

    private function nextJob()
    {
        return $this->getJson(route('api.wa-browser.next'), $this->headers())->assertOk();
    }

    public function test_requests_without_the_current_token_are_rejected(): void
    {
        $this->queued();
        $old = $this->headers();
        $this->settings->regenerateBrowserToken();

        $this->getJson(route('api.wa-browser.next'))->assertUnauthorized();
        $this->getJson(route('api.wa-browser.next'), $old)->assertUnauthorized();
        $this->postJson(route('api.wa-browser.result'), ['id' => 1, 'status' => 'sent'])->assertUnauthorized();
        $this->assertSame('queued', WaMessage::sole()->status);
    }

    public function test_one_message_is_claimed_then_the_gap_applies_and_the_result_is_recorded(): void
    {
        $first = $this->queued();
        $this->queued('628120000002');

        $this->nextJob()->assertJsonPath('job.id', $first->id)->assertJsonPath('job.phone', '628120000001');
        $this->nextJob()->assertJsonPath('job', null)->assertJsonPath('reason', 'gap');

        $this->postJson(route('api.wa-browser.result'), ['id' => $first->id, 'status' => 'sent'], $this->headers())->assertOk();
        // Laporan kedua tidak mengubah hasil yang sudah tercatat.
        $this->postJson(route('api.wa-browser.result'), ['id' => $first->id, 'status' => 'failed'], $this->headers())->assertOk();

        $this->assertSame('sent', $first->fresh()->status);
        $this->assertSame('contacted', $first->fresh()->lead->status);

        $this->travel(61)->seconds();
        $this->nextJob()->assertJsonPath('job.phone', '628120000002');
    }

    public function test_unreported_claim_becomes_unverified_and_a_late_report_is_accepted(): void
    {
        $message = $this->queued();
        $this->nextJob();
        $this->travel(4)->minutes();

        $this->nextJob()->assertJsonPath('job', null);
        $this->assertSame('unverified', $message->fresh()->status);

        $this->postJson(route('api.wa-browser.result'), ['id' => $message->id, 'status' => 'sent'], $this->headers());
        $this->assertSame('sent', $message->fresh()->status);
    }

    public function test_daily_cap_suppression_and_failure_streak_stop_the_queue(): void
    {
        $suppressed = $this->queued('628120000009');
        WaSuppression::create(['phone' => '628120000009']);
        $this->nextJob()->assertJsonPath('job', null);
        $this->assertSame('cancelled', $suppressed->fresh()->status);

        foreach (range(1, 3) as $i) {
            $this->queued("62812000001{$i}")->update(['status' => 'failed', 'claimed_at' => now()->subMinutes(10 - $i)]);
        }
        $this->queued('628120000020');
        $this->nextJob()->assertJsonPath('reason', 'paused');

        $this->settings->save(['daily_cap' => 3]);
        $this->nextJob()->assertJsonPath('reason', 'cap');
    }

    public function test_queue_is_idle_when_browser_mode_is_off(): void
    {
        $this->queued();
        $this->settings->save(['mode' => 'manual']);

        $this->nextJob()->assertJsonPath('reason', 'disabled');
        $this->assertSame('queued', WaMessage::sole()->status);
    }

    public function test_extension_package_contains_manifest_and_config(): void
    {
        foreach (['chrome', 'firefox'] as $browser) {
            $path = app(WaExtensionPackage::class)->build($browser, 'https://app.example.com:8443/', 'tkn');
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));

            $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
            $this->assertContains('https://app.example.com/*', $manifest['host_permissions']);
            $this->assertSame(['baseUrl' => 'https://app.example.com:8443', 'token' => 'tkn'], json_decode((string) $zip->getFromName('config.json'), true));
            $this->assertNotFalse($zip->locateName('content.js'));
            $this->assertNotFalse($zip->locateName('background.js'));
            $zip->close();
            unlink($path);
        }
    }
}
