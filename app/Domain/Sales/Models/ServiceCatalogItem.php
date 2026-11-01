<?php

namespace App\Domain\Sales\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceCatalogItem extends Model
{
    protected $table = 'service_catalog';

    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean', 'metadata' => 'array'];
}
