<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ProjectMaterialMovement extends Model
{
    use HasFactory;

    protected $table = 'project_material_movements';

    protected $fillable = [
        'movement_number',
        'project_id',
        'site_id',
        'to_site_id',
        'boq_item_id',
        'inventory_id',
        'movement_type',
        'quantity',
        'unit',
        'reference_type',
        'reference_id',
        'movement_date',
        'notes',
        'location',
        'performed_by',
        'verified_by',
        'verified_at',
        'balance_after'
    ];

    protected $casts = [
        'movement_date' => 'date',
        'quantity' => 'decimal:2',
        'balance_after' => 'decimal:2',
        'verified_at' => 'datetime'
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->movement_number)) {
                $model->movement_number = self::generateMovementNumber();
            }
            if (empty($model->movement_date)) {
                $model->movement_date = now();
            }
            if (empty($model->performed_by)) {
                $model->performed_by = auth()->id();
            }
        });
    }

    /**
     * Generate unique movement number: MM-YYYY-0001
     */
    public static function generateMovementNumber(): string
    {
        $year = date('Y');
        $prefix = "MM-{$year}-";

        $lastMovement = self::where('movement_number', 'like', "{$prefix}%")
            ->orderBy('movement_number', 'desc')
            ->first();

        if ($lastMovement) {
            $lastNumber = (int) substr($lastMovement->movement_number, -4);
            $newNumber = $lastNumber + 1;
        } else {
            $newNumber = 1;
        }

        return $prefix . str_pad($newNumber, 4, '0', STR_PAD_LEFT);
    }

    // Relationships
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function boqItem(): BelongsTo
    {
        return $this->belongsTo(ProjectBoqItem::class, 'boq_item_id');
    }

    public function inventory(): BelongsTo
    {
        return $this->belongsTo(ProjectMaterialInventory::class, 'inventory_id');
    }

    public function performedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    // Polymorphic reference to source document
    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    // Movement type helpers
    public function isReceived(): bool
    {
        return $this->movement_type === 'received';
    }

    public function isIssued(): bool
    {
        return $this->movement_type === 'issued';
    }

    public function isAdjustment(): bool
    {
        return $this->movement_type === 'adjustment';
    }

    public function isReturned(): bool
    {
        return $this->movement_type === 'returned';
    }

    public function isTransfer(): bool
    {
        return $this->movement_type === 'transfer';
    }

    public const OUTGOING = ['issued', 'transfer', 'damaged'];

    // Effect on the balance; adjustments are stored already signed
    public function getSignedQuantityAttribute(): float
    {
        return in_array($this->movement_type, self::OUTGOING)
            ? -(float) $this->quantity
            : (float) $this->quantity;
    }

    public function toSite(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'to_site_id');
    }

    public function fromSite(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }

    // A transfer is in transit until Procurement confirms it arrived
    public function isInTransit(): bool
    {
        return $this->movement_type === 'transfer' && $this->to_site_id && !$this->isVerified();
    }

    public function receiveAtDestination(): void
    {
        $source = $this->inventory()->with(['boqItem', 'material'])->first();

        // The BOQ line belongs to the sending project, so the goods travel under their name
        $material = $source->boqItem
            ? ProjectMaterial::firstOrCreate(
                ['name' => mb_substr($source->boqItem->description, 0, 255), 'unit' => $source->boqItem->unit ?: 'pcs'],
                ['current_price' => 0]
            )
            : $source->material;

        $projectId = Site::whereKey($this->to_site_id)->value('project_id') ?: $source->project_id;

        $stock = ProjectMaterialInventory::firstOrCreate(
            ['project_id' => $projectId, 'site_id' => $this->to_site_id, 'boq_item_id' => null, 'material_id' => $material->id],
            ['quantity' => 0, 'quantity_used' => 0]
        );
        $stock->receive((float) $this->quantity);

        self::create([
            'project_id' => $projectId,
            'site_id' => $this->to_site_id,
            'inventory_id' => $stock->id,
            'movement_type' => 'received',
            'quantity' => $this->quantity,
            'unit' => $this->unit,
            'reference_type' => self::class,
            'reference_id' => $this->id,
            'notes' => 'Transferred from ' . ($this->fromSite?->name ?? 'unassigned stock'),
            'verified_by' => auth()->id(),
            'verified_at' => now(),
            'balance_after' => $stock->quantity - $stock->quantity_used,
        ]);

        $this->verify();
    }

    public function isVerified(): bool
    {
        return $this->verified_by !== null;
    }

    // Verify movement
    public function verify(?int $userId = null): void
    {
        $this->verified_by = $userId ?? auth()->id();
        $this->verified_at = now();
        $this->save();
    }

    // Movement type badge helper
    public function getMovementTypeBadgeClassAttribute(): string
    {
        return match($this->movement_type) {
            'received' => 'success',
            'issued' => 'warning',
            'adjustment' => 'info',
            'damaged' => 'danger',
            'returned' => 'primary',
            'transfer' => 'secondary',
            default => 'secondary'
        };
    }

    // Movement type label
    public function getMovementTypeLabelAttribute(): string
    {
        return match($this->movement_type) {
            'received' => 'Received',
            'issued' => 'Issued',
            'adjustment' => 'Adjustment',
            'damaged' => 'Damaged',
            'returned' => 'Returned',
            'transfer' => 'Transfer',
            default => ucfirst($this->movement_type)
        };
    }

    // Create movement from inspection
    public static function createFromInspection(MaterialInspection $inspection): self
    {
        return self::create([
            'project_id' => $inspection->project_id,
            'boq_item_id' => $inspection->boq_item_id,
            'movement_type' => 'received',
            'quantity' => $inspection->quantity_accepted,
            'unit' => $inspection->boqItem?->unit,
            'reference_type' => MaterialInspection::class,
            'reference_id' => $inspection->id,
            'movement_date' => now(),
            'notes' => "Received from inspection #{$inspection->inspection_number}",
            'performed_by' => auth()->id() ?? $inspection->inspector_id
        ]);
    }

    // Create issue movement
    public static function createIssue(
        int $projectId,
        ?int $boqItemId,
        float $quantity,
        ?string $unit = null,
        ?string $notes = null,
        ?string $location = null,
        ?int $inventoryId = null
    ): self {
        // Several non-BOQ materials share an empty BOQ item, so prefer the exact stock row
        $inventory = $inventoryId
            ? ProjectMaterialInventory::find($inventoryId)
            : ProjectMaterialInventory::where('project_id', $projectId)->where('boq_item_id', $boqItemId)->first();

        $movement = self::create([
            'project_id' => $projectId,
            'site_id' => $inventory?->site_id,
            'boq_item_id' => $boqItemId,
            'movement_type' => 'issued',
            'quantity' => $quantity,
            'unit' => $unit,
            'movement_date' => now(),
            'notes' => $notes,
            'location' => $location,
            'performed_by' => auth()->id()
        ]);

        // Update inventory
        if ($inventory) {
            $inventory->increment('quantity_used', $quantity);
            $movement->inventory_id = $inventory->id;
            $movement->balance_after = $inventory->quantity - $inventory->quantity_used;
            $movement->save();
        }

        // Update BOQ item
        if ($boqItemId) {
            $boqItem = ProjectBoqItem::find($boqItemId);
            if ($boqItem) {
                $boqItem->increment('quantity_used', $quantity);
            }
        }

        return $movement;
    }

    // Scopes
    public function scopeForSite($query, $siteId)
    {
        return $siteId ? $query->where('site_id', $siteId) : $query->whereNull('site_id');
    }

    public function scopeForProject($query, $projectId)
    {
        return $query->where('project_id', $projectId);
    }

    public function scopeForBoqItem($query, $boqItemId)
    {
        return $query->where('boq_item_id', $boqItemId);
    }

    public function scopeOfType($query, $type)
    {
        return $query->where('movement_type', $type);
    }

    public function scopeReceived($query)
    {
        return $query->where('movement_type', 'received');
    }

    public function scopeIssued($query)
    {
        return $query->where('movement_type', 'issued');
    }

    public function scopeInDateRange($query, $startDate, $endDate)
    {
        return $query->whereBetween('movement_date', [$startDate, $endDate]);
    }

    public function scopeVerified($query)
    {
        return $query->whereNotNull('verified_by');
    }

    public function scopeUnverified($query)
    {
        return $query->whereNull('verified_by');
    }
}
