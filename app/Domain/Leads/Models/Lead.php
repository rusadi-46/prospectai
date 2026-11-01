<?php

namespace App\Domain\Leads\Models;

use App\Domain\AI\Models\OpportunityAnalysis;
use App\Domain\Auditing\Models\WebsiteAudit;
use App\Domain\Crawling\Models\CrawlRun;
use App\Domain\CRM\Models\CrmActivity;
use App\Domain\Proposals\Models\Proposal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lead extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = ['source_metadata' => 'array', 'last_crawled_at' => 'datetime'];

    public function contacts(): HasMany
    {
        return $this->hasMany(LeadContact::class);
    }

    public function crawlRuns(): HasMany
    {
        return $this->hasMany(CrawlRun::class);
    }

    public function audits(): HasMany
    {
        return $this->hasMany(WebsiteAudit::class);
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(Proposal::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(CrmActivity::class);
    }

    public function opportunityAnalyses(): HasMany
    {
        return $this->hasMany(OpportunityAnalysis::class);
    }
}
