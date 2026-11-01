<?php

namespace App\Console\Commands;

use App\Domain\Discovery\Services\PlacesSettings;
use App\Domain\Leads\Models\Lead;
use Illuminate\Console\Command;

/**
 * "Safe" storage mode: Google-sourced contact fields (phone, address, rating, review count, Maps URL) expire after
 * the retention period. The place_id, the business name/website needed to identify the lead, and everything derived
 * from the business's OWN website (audit, emails, notes, deals) are kept. This reduces, but does not remove, the
 * risk of conflicting with Google's caching terms; confirm the terms that apply to your account.
 */
class PurgeGooglePlacesData extends Command
{
    protected $signature = 'prospectai:purge-google-data {--dry-run : Only report what would be cleared}';

    protected $description = 'Clear expired Google Places contact fields from leads (safe storage mode).';

    public function handle(PlacesSettings $settings): int
    {
        if ($settings->all()['storage'] === 'full') {
            $this->info('Storage mode is "full": nothing is purged.');

            return self::SUCCESS;
        }

        $count = 0;
        Lead::where('source', 'google_places')->whereNotNull('source_metadata')->chunkById(200, function ($leads) use (&$count) {
            foreach ($leads as $lead) {
                $meta = $lead->source_metadata ?? [];
                $expires = $meta['google_expires_at'] ?? null;
                if (! $expires || now()->lt($expires) || ! empty($meta['google_purged_at'])) {
                    continue;
                }

                $count++;
                if ($this->option('dry-run')) {
                    continue;
                }

                unset($meta['user_rating_count'], $meta['maps_url']);
                $meta['google_purged_at'] = now()->toIso8601String();
                $lead->update(['phone' => null, 'address' => null, 'business_rating' => null, 'source_metadata' => $meta]);
            }
        });

        $this->info(($this->option('dry-run') ? 'Would clear' : 'Cleared')." Google-sourced fields on {$count} lead(s).");

        return self::SUCCESS;
    }
}
