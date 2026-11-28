<?php

namespace App\Http\Controllers;

use App\Domain\AI\Services\AiGate;
use App\Domain\AI\Services\AiSettings;
use App\Domain\AI\Services\BusinessAnalysisManager;
use App\Domain\AI\Services\ClaudeClient;
use App\Domain\Intelligence\Services\PageSpeedService;
use App\Domain\Proposals\Services\CompanyProfile;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SettingsController extends Controller
{
    public function index(AiSettings $ai, AiGate $gate, ClaudeClient $claude, BusinessAnalysisManager $analysis, CompanyProfile $company)
    {
        $usage = collect($gate->profileUsage())->keyBy('profile');

        return Inertia::render('ProspectAI/Settings', [
            'defaultProvider' => config('prospectai.ai.default_provider'),
            'integrations' => [
                'google_places' => filled(config('prospectai.google_places.key')),
                'claude' => $claude->available(),
                'openai' => filled(config('prospectai.openai.key')),
                'opencode' => filled(config('prospectai.opencode.key')),
                'mail' => config('mail.default') !== 'log',
            ],
            'ai' => ['settings' => $ai->all(), 'usage' => $gate->status()],
            'aiRoutes' => $this->routes($claude, $analysis),
            'cliProfiles' => $this->cliProfiles($claude, $usage->all()),
            'profileUsage' => $usage->values()->all(),
            'company' => $company->get(),
            'extras' => [
                'pagespeed' => PageSpeedService::enabled(),
                'free_audit_url' => config('prospectai.free_audit.enabled') ? route('free-audit.form') : null,
            ],
        ]);
    }

    /** Sender identity and social proof printed on every proposal. */
    public function updateCompany(Request $request, CompanyProfile $company)
    {
        $data = $request->validate([
            'name' => 'nullable|string|max:120', 'email' => 'nullable|email|max:160', 'phone' => 'nullable|string|max:40',
            'website' => 'nullable|string|max:160', 'about' => 'nullable|string|max:1500',
            'strengths' => 'nullable|array|max:8', 'strengths.*' => 'string|max:200',
            'portfolio' => 'nullable|array|max:10', 'portfolio.*' => 'string|max:200',
            'testimonials' => 'nullable|array|max:6', 'testimonials.*.quote' => 'required|string|max:400', 'testimonials.*.author' => 'nullable|string|max:120',
        ]);
        $data['portfolio'] = array_values(array_filter(array_map('trim', $data['portfolio'] ?? [])));
        $data['strengths'] = array_values(array_filter(array_map('trim', $data['strengths'] ?? [])));
        $data['testimonials'] = array_values(array_map(fn ($t) => ['quote' => trim($t['quote']), 'author' => trim((string) ($t['author'] ?? ''))], $data['testimonials'] ?? []));
        $company->save($data);

        return back()->with('success', 'Profil perusahaan disimpan. Berlaku untuk semua proposal.');
    }

    public function updateAi(Request $request, AiSettings $ai)
    {
        $data = $request->validate([
            'enabled' => 'required|boolean',
            'five_hour_token_cap' => 'required|integer|min:0|max:50000000',
            'weekly_token_cap' => 'required|integer|min:0|max:50000000',
            'max_output_tokens' => 'required|integer|min:100|max:4000',
            'max_input_chars' => 'required|integer|min:1000|max:30000',
            'cache_days' => 'required|integer|min:1|max:365',
        ]);
        $ai->save($data);

        return back()->with('success', 'Pengaturan AI disimpan.');
    }

    /** Which backend each AI feature uses right now. Usage profiles match the labels AiGate records. */
    private function routes(ClaudeClient $claude, BusinessAnalysisManager $analysis): array
    {
        $claudeProfile = $claude->transport() === 'cli'
            ? 'cli:'.$claude->profile()
            : AiGate::profileForUrl((string) config('prospectai.claude.endpoint'));
        $viaClaude = fn () => [
            'backend' => 'Claude '.($claude->transport() === 'cli' ? 'CLI' : 'API'), 'model' => $claude->model(),
            'profile' => $claudeProfile, 'available' => $claude->available(),
        ];
        $viaOpenAi = fn (string $cfg) => [
            'backend' => 'OpenAI-compatible', 'model' => (string) config("{$cfg}.model"),
            'profile' => AiGate::profileForUrl((string) config("{$cfg}.base_url")), 'available' => filled(config("{$cfg}.api_key")),
        ];

        $main = $analysis->describe();
        $mainRoute = $main['provider'] === 'claude' ? $viaClaude() : [
            'backend' => ucfirst($main['provider']).' API', 'model' => $main['model'],
            'profile' => AiGate::profileForUrl((string) config("prospectai.{$main['provider']}.base_url")), 'available' => $main['available'],
        ];

        return [
            ['key' => 'analysis', 'label' => 'Cari bisnis, analisis lead, kompetitor & proposal', 'env' => 'PROSPECTAI_AI_PROVIDER'] + $mainRoute,
            ['key' => 'copilot', 'label' => 'Campaigns: draf email & klasifikasi balasan', 'env' => 'PROSPECTAI_AI_DRIVER']
            + (config('prospectai-copilot.ai.driver') === 'claude' ? $viaClaude() : $viaOpenAi('prospectai-copilot.ai')),
        ];
    }

    /** Login profiles the CLI can use; only the folder's existence is checked, never its contents. */
    private function cliProfiles(ClaudeClient $claude, array $usage): array
    {
        $home = (config('prospectai.claude.cli.home') ?: getenv('HOME')) ?: '';
        $active = $claude->transport() === 'cli' ? $claude->profile() : null;

        return collect(config('prospectai.claude.cli.profiles', []))->map(function ($dir, $name) use ($home, $active, $usage) {
            $path = $dir === null ? rtrim($home, '/').'/.claude' : (str_starts_with($dir, '/') ? $dir : rtrim($home, '/').'/'.$dir);
            $u = $usage['cli:'.$name] ?? null;

            return [
                'name' => $name, 'dir' => $path, 'exists' => is_dir($path), 'active' => $name === $active,
                'requests' => $u['requests'] ?? 0, 'tokens' => $u['tokens'] ?? 0, 'last_used_at' => $u['last_used_at'] ?? null,
            ];
        })->values()->all();
    }
}
