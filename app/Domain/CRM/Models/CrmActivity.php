<?php

namespace App\Domain\CRM\Models;

use Illuminate\Database\Eloquent\Model;

class CrmActivity extends Model
{
    protected $guarded = [];

    protected $casts = ['occurred_at' => 'datetime'];
}
