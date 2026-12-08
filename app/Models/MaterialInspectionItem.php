<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaterialInspectionItem extends Model
{
    protected $fillable = ['material_inspection_id', 'purchase_item_id', 'quantity_delivered', 'quantity_accepted'];

    protected $casts = [
        'quantity_delivered' => 'decimal:2',
        'quantity_accepted' => 'decimal:2',
    ];

    public function purchaseItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseItem::class);
    }
}
