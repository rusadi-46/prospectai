<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Starter service list for an Indonesian web/SEO agency. Prices are PLACEHOLDERS (IDR) —
 * replace them with your own rates in Sales → Services before sending any proposal.
 */
class ServiceCatalogSeeder extends Seeder
{
    public function run(): void
    {
        // Codes match OpportunityRecommendationService::service_key so recommendations map to a priced service.
        $rows = [
            ['web_development', 'Pembuatan Website Company Profile', 'web', 'fixed', 3500000],
            ['website_redesign', 'Redesign & Perbaikan Website (UX)', 'web', 'fixed', 5000000],
            ['seo_geo', 'SEO Teknis & Optimasi Konten (SEO/GEO)', 'seo', 'fixed', 2500000],
            ['local_seo', 'SEO Lokal & Google Business Profile', 'seo', 'monthly', 1500000],
            ['analytics_setup', 'Setup Analytics & Tracking Konversi', 'marketing', 'fixed', 1000000],
            ['maintenance', 'Maintenance Website (WordPress)', 'web', 'monthly', 750000],
            ['ai_chatbot', 'Chatbot Layanan Pelanggan', 'ai', 'fixed', 2000000],
        ];
        foreach ($rows as [$code, $name, $cat, $billing, $price]) {
            DB::table('service_catalog')->updateOrInsert(
                ['workspace_key' => 'internal', 'code' => $code],
                ['name' => $name, 'category' => $cat, 'billing_type' => $billing, 'default_price' => $price, 'currency' => 'IDR',
                    'description' => 'Harga contoh — sesuaikan dengan tarif Anda.', 'is_active' => true,
                    'metadata' => json_encode(['placeholder_price' => true]), 'created_at' => now(), 'updated_at' => now()]
            );
        }
    }
}
