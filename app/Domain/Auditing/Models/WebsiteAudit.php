<?php

namespace App\Domain\Auditing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WebsiteAudit extends Model
{
    protected $guarded = [];

    protected $casts = ['scores' => 'array', 'summary' => 'array', 'audited_at' => 'datetime'];

    public function findings(): HasMany
    {
        return $this->hasMany(AuditFinding::class);
    }
}
