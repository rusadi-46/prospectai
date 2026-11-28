<?php

namespace App\Domain\Proposals\Services;

use App\Domain\Intelligence\Models\LighthouseReport;
use App\Domain\Proposals\Models\Proposal;
use Illuminate\Support\Facades\Storage;

/** Everything the proposal document needs, for the internal print view and the client's online link alike. */
class ProposalDocument
{
    public function __construct(private CompanyProfile $company) {}

    /** @return array<string,mixed> */
    public function data(Proposal $proposal, bool $public = false): array
    {
        $proposal->loadMissing(['items', 'lead']);
        $report = LighthouseReport::where('lead_id', $proposal->lead_id)->where('status', 'completed')->where('strategy', 'mobile')->latest('id')->first();
        $path = $report?->metrics['screenshot_path'] ?? null;
        $shot = null;
        // Embedded as a data URI: the image is private and never gets a public URL of its own.
        if ($path && Storage::disk('local')->exists($path) && Storage::disk('local')->size($path) < 2_000_000) {
            $shot = 'data:image/jpeg;base64,'.base64_encode(Storage::disk('local')->get($path));
        }

        return [
            'proposal' => $proposal,
            'company' => $this->company->get(),
            'screenshot' => $shot,
            'speed' => $report?->scores['performance'] ?? null,
            'checkedAt' => $report?->finished_at,
            'public' => $public,
        ];
    }
}
