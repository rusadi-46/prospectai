<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProspectAISettingsSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'default_currency' => ['value' => 'IDR'],
            'proposal_validity_days' => ['value' => 14],
            'outreach_requires_approval' => ['value' => true],
        ] as $key => $value) {
            DB::table('prospectai_settings')->updateOrInsert(['key' => $key], ['value' => json_encode($value), 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
