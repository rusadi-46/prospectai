<?php

namespace App\Domain\AI\Models;

use Illuminate\Database\Eloquent\Model;

class OpportunityAnalysis extends Model
{
    protected $guarded = [];

    protected $casts = ['analysis' => 'array'];
}
