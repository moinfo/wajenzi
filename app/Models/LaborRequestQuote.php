<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LaborRequestQuote extends Model
{
    protected $fillable = [
        'labor_request_id', 'artisan_id', 'amount', 'attachment', 'notes', 'is_recommended', 'created_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'is_recommended' => 'boolean',
    ];

    public function artisan(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'artisan_id');
    }
}
