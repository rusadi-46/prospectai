<?php

namespace Tests\Feature\ProspectAI;

use App\Domain\AI\Services\AiBudgetExceededException;
use App\Domain\AI\Services\AiGate;
use App\Domain\AI\Services\AiSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AiUsageWindowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-30 10:00:00', 'UTC'));
        $this->caps(fiveHour: 1000, weekly: 2500);
    }

    private function caps(int $fiveHour, int $weekly): void
    {
        app(AiSettings::class)->save(['enabled' => true, 'five_hour_token_cap' => $fiveHour, 'weekly_token_cap' => $weekly]);
    }

    private function gate(): AiGate
    {
        return app(AiGate::class);
    }

    /** @return array<string,mixed> */
    private function window(string $key): array
    {
        return collect($this->gate()->status()['windows'])->firstWhere('key', $key);
    }

    private function blockedMessage(): ?string
    {
        try {
            $this->gate()->assertAllowed();
        } catch (AiBudgetExceededException $e) {
            return $e->getMessage();
        }

        return null;
    }

    public function test_unused_windows_are_open_and_have_no_reset_time(): void
    {
        $this->assertNull($this->blockedMessage());
        $this->assertSame(1000, $this->gate()->status()['remaining']);
        $this->assertSame(0, $this->window('five_hour')['used']);
        $this->assertNull($this->window('five_hour')['resets_at']);
        $this->assertNull($this->window('week')['resets_at']);
    }

    public function test_windows_start_at_the_first_request_and_later_requests_do_not_move_them(): void
    {
        $this->gate()->record(100, 50);
        $this->travel(4)->hours();
        $this->gate()->record(10, 5);

        $this->assertSame(165, $this->window('five_hour')['used']);
        $this->assertSame(2, $this->window('five_hour')['requests']);
        $this->assertSame('2026-11-30T15:00:00+00:00', $this->window('five_hour')['resets_at']);
        $this->assertSame('2026-12-07T10:00:00+00:00', $this->window('week')['resets_at']);
    }

    public function test_five_hour_cap_blocks_until_the_window_ends_while_the_week_keeps_counting(): void
    {
        $this->gate()->record(900, 100);

        $this->travel(2)->hours();
        $this->travel(45)->minutes();
        $this->assertSame('Batas token AI per 5 jam tercapai (1.000 dari 1.000). Reset dalam 2 jam 15 menit.', $this->blockedMessage());
        $this->assertSame(0, $this->gate()->status()['remaining']);

        $this->travelTo(Carbon::parse('2026-11-30 15:00:00', 'UTC'));
        $this->assertNull($this->blockedMessage());
        $this->assertSame(0, $this->window('five_hour')['used']);
        $this->assertSame(1000, $this->window('week')['used']);

        $this->gate()->record(200, 0);
        $this->assertSame(200, $this->window('five_hour')['used']);
        $this->assertSame(1, $this->window('five_hour')['requests']);
        $this->assertSame('2026-11-30T20:00:00+00:00', $this->window('five_hour')['resets_at']);
        $this->assertSame(1200, $this->window('week')['used']);
    }

    public function test_weekly_cap_blocks_after_the_five_hour_window_resets_and_clears_after_seven_days(): void
    {
        $this->gate()->record(2500, 0);

        $this->travel(1)->days();
        $this->assertSame('Batas token AI mingguan tercapai (2.500 dari 2.500). Reset dalam 6 hari.', $this->blockedMessage());

        $this->travel(6)->days();
        $this->assertNull($this->blockedMessage());
        $this->assertSame(0, $this->window('week')['used']);
    }

    public function test_when_both_caps_are_hit_the_later_reset_is_reported(): void
    {
        $this->gate()->record(3000, 0);

        $this->assertStringStartsWith('Batas token AI mingguan tercapai', (string) $this->blockedMessage());
        $this->assertSame($this->blockedMessage(), $this->gate()->status()['blocked_reason']);
    }

    public function test_a_zero_cap_switches_ai_calls_off_without_a_reset_time(): void
    {
        $this->caps(fiveHour: 0, weekly: 2500);

        $this->assertSame('Batas token AI per 5 jam diatur 0, jadi AI tidak dipanggil.', $this->blockedMessage());
    }

    public function test_monthly_report_totals_are_still_recorded_but_no_longer_block(): void
    {
        $this->caps(fiveHour: 1_000_000, weekly: 1_000_000);
        $this->gate()->record(500_000, 0);
        $this->travel(8)->days();
        $this->caps(fiveHour: 1000, weekly: 2500);

        $this->assertNull($this->blockedMessage());
        $this->travelTo(Carbon::parse('2026-11-30 10:00:00', 'UTC'));
        $this->assertSame(500_000, $this->gate()->usedTokens());
        $this->assertSame(500_000, $this->gate()->status()['month_tokens']);
    }

    public function test_pages_that_show_usage_receive_both_windows_and_the_block_reason(): void
    {
        $this->gate()->record(1000, 0);
        $this->actingAs(User::factory()->create());

        $this->get('/settings/prospectai')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('ai.usage.windows', 2)->where('ai.usage.remaining', 0));
        $this->get('/discovery')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('ai.windows', 2)->where('ai.blocked_reason', 'Batas token AI per 5 jam tercapai (1.000 dari 1.000). Reset dalam 5 jam.'));
        $this->get('/overview')->assertOk();
    }

    public function test_both_caps_are_saved_from_the_settings_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->put('/settings/prospectai/ai', [
                'enabled' => true, 'five_hour_token_cap' => 40000, 'weekly_token_cap' => 300000,
                'max_output_tokens' => 900, 'max_input_chars' => 6000, 'cache_days' => 30,
            ])->assertSessionHasNoErrors();

        $saved = app(AiSettings::class)->all();
        $this->assertSame(40000, $saved['five_hour_token_cap']);
        $this->assertSame(300000, $saved['weekly_token_cap']);
        $this->assertArrayNotHasKey('monthly_token_cap', $saved);
    }
}
