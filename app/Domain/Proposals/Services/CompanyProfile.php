<?php

namespace App\Domain\Proposals\Services;

use Illuminate\Support\Facades\DB;

/**
 * Who sends the proposals: identity on the cover and signature, plus the "why us" section (about, portfolio,
 * testimonials) that gives the client social proof. Edited in Integrasi; .env PROSPECTAI_COMPANY_* are the fallback.
 */
class CompanyProfile
{
    private const KEY = 'company.profile';

    /** @return array{name:?string,email:?string,phone:?string,website:?string,about:?string,strengths:list<string>,portfolio:list<string>,testimonials:list<array{quote:string,author:string}>} */
    public function get(): array
    {
        $env = (array) config('prospectai.company', []);
        $stored = [];
        try {
            $raw = DB::table('prospectai_settings')->where('key', self::KEY)->value('value');
            $stored = is_string($raw) ? (json_decode($raw, true)['value'] ?? []) : [];
        } catch (\Throwable) {
            // settings table missing (fresh install): fall back to .env only
        }

        return [
            'name' => ($stored['name'] ?? null) ?: ($env['name'] ?? null),
            'email' => ($stored['email'] ?? null) ?: ($env['email'] ?? null),
            'phone' => ($stored['phone'] ?? null) ?: ($env['phone'] ?? null),
            'website' => ($stored['website'] ?? null) ?: ($env['website'] ?? null),
            'about' => $stored['about'] ?? null,
            'strengths' => array_values(array_filter((array) ($stored['strengths'] ?? []), 'is_string')),
            'portfolio' => array_values(array_filter((array) ($stored['portfolio'] ?? []), 'is_string')),
            'testimonials' => array_values(array_filter((array) ($stored['testimonials'] ?? []), fn ($t) => is_array($t) && trim((string) ($t['quote'] ?? '')) !== '')),
        ];
    }

    public function save(array $data): void
    {
        DB::table('prospectai_settings')->updateOrInsert(
            ['key' => self::KEY],
            ['value' => json_encode(['value' => $data], JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now()]
        );
    }

    /** True when there is something worth a "why us" section. */
    public function hasProof(array $p): bool
    {
        return filled($p['about']) || $p['strengths'] !== [] || $p['portfolio'] !== [] || $p['testimonials'] !== [];
    }
}
