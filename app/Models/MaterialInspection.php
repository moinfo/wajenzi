<?php

namespace App\Models;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RingleSoft\LaravelProcessApproval\Contracts\ApprovableModel;
use RingleSoft\LaravelProcessApproval\Enums\ApprovalStatusEnum;
use RingleSoft\LaravelProcessApproval\ProcessApproval;
use RingleSoft\LaravelProcessApproval\Traits\Approvable;
use App\Models\Concerns\CascadesApprovalRecords;

class MaterialInspection extends Model implements ApprovableModel
{
    use HasFactory, CascadesApprovalRecords;
    use Approvable {
        approve as protected approveStep;
    }

    public const SIGNATURE_REQUIRED = 'Upload your signature on your profile page before signing inspections.';

    // Disable auto-incrementing (table has manual ID management)
    public $incrementing = false;

    protected $table = 'material_inspections';

    protected $fillable = [
        'id',
        'inspection_number',
        'supplier_receiving_id',
        'project_id',
        'boq_item_id',
        'inspection_date',
        'quantity_delivered',
        'quantity_accepted',
        'quantity_rejected',
        'overall_condition',
        'overall_result',
        'rejection_reason',
        'inspection_notes',
        'criteria_checklist',
        'inspector_id',
        'verifier_id',
        'inspector_signature',
        'verifier_signature',
        'stock_updated',
        'stock_updated_at',
        'status',
        'document_number'
    ];

    protected $casts = [
        'inspection_date' => 'date',
        'quantity_delivered' => 'decimal:2',
        'quantity_accepted' => 'decimal:2',
        'quantity_rejected' => 'decimal:2',
        'criteria_checklist' => 'array',
        'stock_updated' => 'boolean',
        'stock_updated_at' => 'datetime'
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            // Skip ids still held by approval records of deleted inspections,
            // otherwise the new one inherits them and cannot be submitted
            if (empty($model->id)) {
                $used = DB::table('process_approval_statuses')
                    ->where('approvable_type', $model->getMorphClass())
                    ->max('approvable_id');
                $model->id = max((int) self::max('id'), (int) $used) + 1;
            }
            if (empty($model->inspection_number)) {
                $model->inspection_number = self::generateInspectionNumber();
            }
            if (empty($model->inspection_date)) {
                $model->inspection_date = now();
            }
            if (empty($model->inspector_id)) {
                $model->inspector_id = auth()->id();
            }
            // Keep the signature the inspector had when signing
            if (empty($model->inspector_signature)) {
                $model->inspector_signature = User::find($model->inspector_id)?->file;
            }
        });

        // Re-register the Approvable trait's created hook since overriding boot() prevents it from running
        static::created(static function ($model) {
            $model->approvalStatus()->create([
                'steps' => $model->approvalFlowSteps()->map(fn($item) => $item->toApprovalStatusArray()),
                'status' => ApprovalStatusEnum::CREATED->value,
                'creator_id' => auth()->id(),
            ]);
        });

        static::saving(function ($model) {
            // Ensure quantities are consistent
            $model->quantity_rejected = $model->quantity_delivered - $model->quantity_accepted;

            // Auto-determine result based on acceptance
            if ($model->quantity_accepted == 0) {
                $model->overall_result = 'fail';
            } elseif ($model->quantity_rejected > 0) {
                $model->overall_result = 'conditional';
            } else {
                $model->overall_result = 'pass';
            }
        });
    }

    /**
     * Generate unique inspection number: MI-YYYY-0001
     */
    public static function generateInspectionNumber(): string
    {
        $year = date('Y');
        $prefix = "MI-{$year}-";

        $lastInspection = self::where('inspection_number', 'like', "{$prefix}%")
            ->orderBy('inspection_number', 'desc')
            ->first();

        if ($lastInspection) {
            $lastNumber = (int) substr($lastInspection->inspection_number, -4);
            $newNumber = $lastNumber + 1;
        } else {
            $newNumber = 1;
        }

        return $prefix . str_pad($newNumber, 4, '0', STR_PAD_LEFT);
    }

    // Relationships
    public function supplierReceiving(): BelongsTo
    {
        return $this->belongsTo(SupplierReceiving::class, 'supplier_receiving_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function boqItem(): BelongsTo
    {
        return $this->belongsTo(ProjectBoqItem::class, 'boq_item_id');
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspector_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verifier_id');
    }

    // Calculated attributes
    public function getAcceptanceRateAttribute(): float
    {
        if ($this->quantity_delivered <= 0) {
            return 0;
        }
        return ($this->quantity_accepted / $this->quantity_delivered) * 100;
    }

    public function getRejectionRateAttribute(): float
    {
        return 100 - $this->acceptance_rate;
    }

    public function isPassed(): bool
    {
        return $this->overall_result === 'pass';
    }

    public function isFailed(): bool
    {
        return $this->overall_result === 'fail';
    }

    public function isConditional(): bool
    {
        return $this->overall_result === 'conditional';
    }

    // The package ignores the "active" flag; switched-off steps must not be asked for
    public function approvalFlowSteps(): Collection
    {
        return \RingleSoft\LaravelProcessApproval\Models\ProcessApprovalFlowStep::query()
            ->whereHas('processApprovalFlow', fn ($flow) => $flow->where('approvable_type', self::getApprovableType()))
            ->where('active', 1)
            ->orderBy('order')->orderBy('id')
            ->get();
    }

    // Every approval is a signature on the inspection form
    public function approve($comment = null, ?Authenticatable $user = null): \RingleSoft\LaravelProcessApproval\Models\ProcessApproval|bool|RedirectResponse
    {
        $signer = $user ?? auth()->user();

        if (blank($signer?->file)) {
            throw new \DomainException(self::SIGNATURE_REQUIRED);
        }

        return $this->approveStep($comment, $user);
    }

    /** The inspector as named on the printed form. */
    public function inspectorBlock(): array
    {
        return [
            'name' => $this->inspector?->name,
            'title' => $this->inspector?->designation ?: $this->inspector?->roles->first()?->name,
            'date' => $this->inspection_date?->format('d M Y'),
            'signature' => self::signatureDataUri($this->inspector_signature ?: $this->inspector?->file),
        ];
    }

    // Signature files live outside the project folder, so the PDF gets them inline
    private static function signatureDataUri(?string $path): ?string
    {
        $file = $path ? public_path(ltrim($path, '/')) : null;

        return $file && is_file($file)
            ? 'data:' . mime_content_type($file) . ';base64,' . base64_encode(file_get_contents($file))
            : null;
    }

    // Approvable interface implementation
    public function onApprovalCompleted(ProcessApproval|\RingleSoft\LaravelProcessApproval\Models\ProcessApproval $approval): bool
    {
        $this->status = 'APPROVED';
        $this->verifier_id = auth()->id();
        $this->verifier_signature = auth()->user()?->file;
        $this->save();

        // Update stock if not already updated
        if (!$this->stock_updated && $this->quantity_accepted > 0) {
            $this->updateStock();
        }

        // Update supplier receiving status
        if ($this->supplierReceiving) {
            $this->supplierReceiving->status = 'inspected';
            $this->supplierReceiving->save();
        }

        return true;
    }

    public function items(): HasMany
    {
        return $this->hasMany(MaterialInspectionItem::class, 'material_inspection_id');
    }

    /**
     * What this inspection puts into stock, one entry per purchase order line.
     * Null when the accepted total cannot be told apart line by line.
     */
    public function stockLines(): ?Collection
    {
        $items = $this->items()->with('purchaseItem')->get();
        if ($items->isNotEmpty()) {
            return $items->filter(fn ($item) => $item->purchaseItem && $item->quantity_accepted > 0)
                ->map(fn ($item) => ['line' => $item->purchaseItem, 'quantity' => (float) $item->quantity_accepted])
                ->values();
        }

        // Inspections recorded as a single total
        $lines = $this->supplierReceiving?->purchase?->purchaseItems ?? collect();
        if ($lines->count() === 1) {
            return collect([['line' => $lines->first(), 'quantity' => (float) $this->quantity_accepted]]);
        }

        $delivered = $this->supplierReceiving?->items;
        $split = $lines->map(fn ($line) => [
            'line' => $line,
            'quantity' => (float) ($delivered ? ($delivered[$line->id] ?? 0) : $line->quantity_received),
        ])->filter(fn ($row) => $row['quantity'] > 0)->values();

        return abs($split->sum('quantity') - (float) $this->quantity_accepted) < 0.01 ? $split : null;
    }

    /**
     * Update inventory stock with accepted materials
     */
    public function updateStock(): void
    {
        if ($this->stock_updated || $this->quantity_accepted <= 0) {
            return;
        }

        DB::transaction(function () {
            $this->bookStock();

            // Update BOQ item received quantity
            if ($this->boqItem) {
                $this->boqItem->increment('quantity_received', $this->quantity_accepted);
                $this->boqItem->updateProcurementStatus();
            }

            // Mark stock as updated
            $this->stock_updated = true;
            $this->stock_updated_at = now();
            $this->save();
        });
    }

    /** Adds each accepted item to the site's stock under its own name. */
    public function bookStock($date = null, ?int $userId = null): void
    {
        $lines = $this->stockLines();
        if ($lines === null) {
            throw new \DomainException('Record the accepted quantity of each item before approving this inspection.');
        }

        $siteId = $this->supplierReceiving?->purchase?->materialRequest?->site_id
            ?: Site::soleIdFor($this->project_id);

        foreach ($lines as ['line' => $line, 'quantity' => $quantity]) {
            $boqItemId = $line->boq_item_id ?: ($lines->count() === 1 ? $this->boq_item_id : null);
            $unit = $line->unit ?: 'pcs';

            // A material is required by the inventory's foreign key
            $material = ProjectMaterial::firstOrCreate(
                ['name' => mb_substr($line->description ?: "Purchase item {$line->id}", 0, 255), 'unit' => $unit],
                ['current_price' => $line->unit_price ?? 0]
            );

            // Kept per site; stock outside the BOQ is also kept apart per material
            $inventory = ProjectMaterialInventory::firstOrCreate(
                ['project_id' => $this->project_id, 'site_id' => $siteId, 'boq_item_id' => $boqItemId]
                    + ($boqItemId ? [] : ['material_id' => $material->id]),
                ['material_id' => $material->id, 'quantity' => 0, 'quantity_used' => 0]
            );

            $inventory->increment('quantity', $quantity);
            $inventory->last_updated_at = now();
            $inventory->save();

            ProjectMaterialMovement::create([
                'movement_number' => ProjectMaterialMovement::generateMovementNumber(),
                'project_id' => $this->project_id,
                'site_id' => $inventory->site_id,
                'boq_item_id' => $boqItemId,
                'inventory_id' => $inventory->id,
                'movement_type' => 'received',
                'quantity' => $quantity,
                'unit' => $unit,
                'reference_type' => self::class,
                'reference_id' => $this->id,
                'movement_date' => $date ?? now(),
                'notes' => "Materials received from inspection {$this->inspection_number}",
                'performed_by' => $userId ?? auth()->id() ?? $this->inspector_id,
                'balance_after' => $inventory->quantity - $inventory->quantity_used
            ]);
        }
    }

    /**
     * Item-by-item quantities for a delivery. Without them, a delivery accepted in
     * full (or of a single item) can still be split; a part rejection cannot.
     */
    public static function itemsFromInput(SupplierReceiving $receiving, ?array $input, float $delivered, float $accepted): ?array
    {
        $lines = $receiving->purchase?->purchaseItems ?? collect();

        if ($input) {
            return $lines->map(fn ($line) => [
                'purchase_item_id' => $line->id,
                'quantity_delivered' => (float) ($input[$line->id]['delivered'] ?? 0),
                'quantity_accepted' => (float) ($input[$line->id]['accepted'] ?? 0),
            ])->filter(fn ($row) => $row['quantity_delivered'] > 0)->values()->all();
        }

        if ($lines->count() === 1) {
            return [['purchase_item_id' => $lines->first()->id, 'quantity_delivered' => $delivered, 'quantity_accepted' => $accepted]];
        }

        $split = $lines->mapWithKeys(fn ($line) => [$line->id => $receiving->deliveredQuantity($line)])->filter();

        return abs($split->sum() - $delivered) < 0.01 && abs($delivered - $accepted) < 0.01
            ? $split->map(fn ($qty, $id) => ['purchase_item_id' => $id, 'quantity_delivered' => $qty, 'quantity_accepted' => $qty])->values()->all()
            : null;
    }

    // Status helpers
    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isApproved(): bool
    {
        return strtoupper($this->status) === 'APPROVED';
    }

    // Result badge helper
    public function getResultBadgeClassAttribute(): string
    {
        return match($this->overall_result) {
            'pass' => 'success',
            'conditional' => 'warning',
            'fail' => 'danger',
            default => 'secondary'
        };
    }

    // Condition badge helper
    public function getConditionBadgeClassAttribute(): string
    {
        return match($this->overall_condition) {
            'excellent' => 'success',
            'good' => 'info',
            'acceptable' => 'warning',
            'poor' => 'danger',
            'rejected' => 'danger',
            default => 'secondary'
        };
    }

    // Status badge helper
    public function getStatusBadgeClassAttribute(): string
    {
        return match(strtolower($this->status)) {
            'approved' => 'success',
            'pending' => 'warning',
            'rejected' => 'danger',
            'draft' => 'secondary',
            default => 'secondary'
        };
    }

    // Scopes
    public function scopeForProject($query, $projectId)
    {
        return $query->where('project_id', $projectId);
    }

    public function scopeForBoqItem($query, $boqItemId)
    {
        return $query->where('boq_item_id', $boqItemId);
    }

    public function scopeApproved($query)
    {
        return $query->whereRaw('UPPER(status) = ?', ['APPROVED']);
    }

    public function scopePendingApproval($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopePassed($query)
    {
        return $query->where('overall_result', 'pass');
    }

    public function scopeFailed($query)
    {
        return $query->where('overall_result', 'fail');
    }
}
