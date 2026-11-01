<?php

namespace App\Domain\Intelligence\Services;

use App\Domain\Leads\Models\Lead;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ContextualCompetitorAiService
{
    public function analyze(Lead $lead, array $benchmark): array
    {
        $provider = config('prospectai.ai.default_provider', 'claude');
        $audit = $lead->audits()->latest()->with('findings')->first();
        $context = [
            'business' => $lead->only(['business_name', 'category', 'website_url', 'address', 'city', 'country']),
            'latest_audit' => ['score' => $audit?->overall_score, 'findings' => $audit?->findings?->map(fn ($f) => $f->only(['category', 'severity', 'title', 'description', 'recommendation'])) ?? []],
            'competitor_benchmark' => $benchmark,
        ];
        $system = 'You are a cautious B2B digital strategy analyst. Analyze only the evidence supplied. Do not invent traffic, revenue, keyword rankings, market share, budgets, or business facts. Distinguish observed facts from hypotheses. Competitor homepage snapshots are incomplete. Return valid JSON with keys: executive_summary, competitive_advantages, gaps, opportunities, recommended_services, prioritized_actions, confidence, missing_information. Each recommendation must include evidence_refs and validation_needed.';

        if ($provider === 'claude') {
            $key = config('prospectai.claude.key');
            if (! $key) {
                throw new RuntimeException('Claude API key is not configured.');
            }
            $response = Http::timeout(90)->withHeaders([
                'x-api-key' => $key,
                'anthropic-version' => config('prospectai.claude.version', '2023-06-01'),
                'content-type' => 'application/json',
            ])->post(config('prospectai.claude.endpoint'), [
                'model' => config('prospectai.claude.model'), 'max_tokens' => 3000,
                'system' => $system,
                'messages' => [['role' => 'user', 'content' => 'Analyze this business and its competitor evidence: '.json_encode($context, JSON_UNESCAPED_SLASHES)]],
            ])->throw()->json();
            $content = collect($response['content'] ?? [])->firstWhere('type', 'text')['text'] ?? '';
        } else {
            $config = config("prospectai.{$provider}");
            if (! in_array($provider, ['openai', 'opencode'], true) || empty($config['key'])) {
                throw new RuntimeException("{$provider} API key is not configured or provider is unsupported.");
            }
            $headers = ['Authorization' => 'Bearer '.$config['key']];
            if ($provider === 'opencode' && ! empty($config['session_header'])) {
                $headers['x-opencode-session'] = $config['session_header'];
            }
            $response = Http::timeout(90)->withHeaders($headers)->post(rtrim($config['base_url'], '/').'/chat/completions', [
                'model' => $config['model'], 'temperature' => 0.2,
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    ['role' => 'system', 'content' => $system],
                    ['role' => 'user', 'content' => 'Analyze this business and its competitor evidence: '.json_encode($context, JSON_UNESCAPED_SLASHES)],
                ],
            ])->throw()->json();
            $content = $response['choices'][0]['message']['content'] ?? '';
        }
        $decoded = json_decode($content, true);
        if (! is_array($decoded)) {
            throw new RuntimeException("{$provider} returned invalid JSON for competitor analysis.");
        }

        return ['provider' => $provider, 'analysis' => $decoded];
    }
}
