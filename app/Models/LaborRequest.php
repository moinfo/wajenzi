<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Notifications\ApprovalNotification;
use RingleSoft\LaravelProcessApproval\Contracts\ApprovableModel;
use RingleSoft\LaravelProcessApproval\Enums\ApprovalStatusEnum;
use RingleSoft\LaravelProcessApproval\ProcessApproval;
use RingleSoft\LaravelProcessApproval\Traits\Approvable;
use App\Models\Concerns\CascadesApprovalRecords;

class LaborRequest extends Model implements ApprovableModel
{
    use HasFactory, Approvable, CascadesApprovalRecords;

    public $incrementing = false;

    protected $table = 'labor_requests';

    protected $fillable = [
        'id',
        'request_number',
        'project_id',
        'site_id',
        'construction_phase_id',
        'phase_area',
        'phase_specification',
        'artisan_id',
        'requested_by',
        'work_description',
        'work_location',
        'estimated_duration_days',
        'start_date',
        'end_date',
        'artisan_assessment',
        'materials_list',
        'materials_included',
        'proposed_amount',
        'negotiated_amount',
        'approved_amount',
        'currency',
        'payment_terms',
        'status',
        'selection_status',
        'selection_sent_by',
        'selection_sent_at',
        'selection_decided_by',
        'selection_decided_at',
        'selection_comment',
        'rejection_reason',
        'approved_by',
        'approved_at'
    ];

    public const PHASE_AREAS = ['Substructure', 'Superstructure', 'Finishing', 'Landscaping'];

    /** Roles that request labour but leave the price and terms to others */
    public const UNPRICED_ROLES = ['Civil Engineer', 'Service Engineer', 'Site Supervisor'];

    /** Roles that may always set the price, even alongside an unpriced role */
    public const PRICING_ROLES = ['System Administrator', 'Managing Director', 'Procurement Officer', 'General Manager'];

    /**
     * Whether a user sees and fills the price, negotiated amount,
     * materials included and payment terms on the request form.
     */
    public static function userCanSetPrice($user): bool
    {
        if (!$user) {
            return false;
        }
        $roles = $user->roles->pluck('name');

        return $roles->intersect(self::PRICING_ROLES)->isNotEmpty()
            || $roles->intersect(self::UNPRICED_ROLES)->isEmpty();
    }

    protected $casts = [
        'materials_list' => 'array',
        'materials_included' => 'boolean',
        'proposed_amount' => 'decimal:2',
        'negotiated_amount' => 'decimal:2',
        'approved_amount' => 'decimal:2',
        'start_date' => 'date',
        'end_date' => 'date',
        'approved_at' => 'datetime',
        'selection_sent_at' => 'datetime',
        'selection_decided_at' => 'datetime'
    ];

    public const MIN_QUOTES = 3;

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = (self::max('id') ?? 0) + 1;
            }
            if (empty($model->request_number)) {
                $model->request_number = self::generateRequestNumber();
            }
            if (empty($model->requested_by)) {
                $model->requested_by = auth()->id();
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
    }

    /**
     * Generate unique request number: LR-YYYY-0001
     */
    public static function generateRequestNumber(): string
    {
        $year = date('Y');
        $prefix = "LR-{$year}-";

        $lastRequest = self::where('request_number', 'like', "{$prefix}%")
            ->orderBy('request_number', 'desc')
            ->first();

        if ($lastRequest) {
            $lastNumber = (int) substr($lastRequest->request_number, -4);
            $newNumber = $lastNumber + 1;
        } else {
            $newNumber = 1;
        }

        return $prefix . str_pad($newNumber, 4, '0', STR_PAD_LEFT);
    }

    // Requests made before phase areas existed only have a BOQ construction phase
    public function getPhaseLabelAttribute(): ?string
    {
        return $this->phase_area ?? $this->constructionPhase?->name;
    }

    // Relationships
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function constructionPhase(): BelongsTo
    {
        return $this->belongsTo(ProjectBoqSection::class, 'construction_phase_id');
    }

    public function artisan(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'artisan_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function contract(): HasOne
    {
        return $this->hasOne(LaborContract::class, 'labor_request_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(LaborRequestComment::class)->orderBy('created_at')->orderBy('id');
    }

    // Supervisors' and engineers' requests start with their Team Leader
    public function approvalFlowSteps(): array|\Illuminate\Support\Collection
    {
        return \App\Models\Concerns\TeamLeaderApproval::steps(self::getApprovableType(), $this->requested_by ?: auth()->id());
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(LaborRequestQuote::class)->orderBy('amount');
    }

    public function selectionSender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'selection_sent_by');
    }

    public function selectionDecider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'selection_decided_by');
    }

    // A sent request reads as Pending until it is approved or rejected
    public function sendForApproval(): void
    {
        DB::transaction(function () {
            $this->update(['status' => 'pending']);

            // Drafts saved earlier hold the approval steps of that time
            $approvalStatus = $this->approvalStatus()->first();
            $approvalStatus->steps = $this->approvalFlowSteps()->map(fn($step) => $step->toApprovalStatusArray());
            $approvalStatus->save();
            $this->unsetRelation('approvalStatus');

            $this->submit();
        });
    }

    // Approved, and Procurement still has to (re)send artisan quotes to the MD
    public function isCollectingQuotes(): bool
    {
        return $this->isApproved()
            && in_array($this->selection_status, [null, 'returned'], true)
            && !$this->contract()->exists();
    }

    // Who the request is waiting for
    public function getStageLabelAttribute(): ?string
    {
        if ($this->isPending()) {
            if (!$this->approvalStatus || $this->approvalStatus->status === ApprovalStatusEnum::CREATED->value) {
                return null;
            }
            $next = $this->nextApprovalStep()?->role?->name;
            $forwarded = $this->approvals->where('approval_action', 'Approved')->sortBy('id')->last();

            return ($forwarded ? "Sent by {$forwarded->approver_name} · " : '') . ($next ? "Waiting for {$next}" : '');
        }

        if (!$this->isApproved()) {
            return null;
        }

        return match ($this->selection_status) {
            null => 'Procurement is collecting artisan quotes',
            'pending' => "Quotes sent by {$this->selectionSender?->name} · Waiting for Managing Director",
            'returned' => 'Quotes returned to Procurement',
            'approved' => 'Artisan approved',
            default => null,
        };
    }

    /**
     * Where the artisan quotes stand with the MD, as [label, badge class],
     * or null before the request reaches artisan selection.
     */
    public function getQuotationStatusAttribute(): ?array
    {
        if (!$this->isApproved() && !$this->isContracted()) {
            return null;
        }

        return match ($this->selection_status) {
            null => ['Quotes not sent to MD', 'secondary'],
            'pending' => ['Quotes pending MD approval', 'warning'],
            'returned' => ['Quotes returned by MD', 'danger'],
            'approved' => ['Quotes approved by MD', 'success'],
            default => null,
        };
    }

    public function notifyUsers(iterable $users, string $title, string $body): void
    {
        foreach ($users as $user) {
            try {
                $user->notify(new ApprovalNotification([
                    'staff_id' => $user->id,
                    'title' => $title,
                    'body' => $body,
                    'link' => "labor/requests/{$this->id}",
                    'document_id' => (string) $this->id,
                    'document_type_id' => '0',
                ]));
            } catch (\Throwable $e) {
                // A mail failure must not undo the action that triggered the notice
                Log::warning("Labor request notification failed for user {$user->id}: " . $e->getMessage());
            }
        }
    }

    // Approvable interface implementation
    public function onApprovalCompleted(ProcessApproval|\RingleSoft\LaravelProcessApproval\Models\ProcessApproval $approval): bool
    {
        $this->status = 'approved';
        $this->approved_by = auth()->id();
        $this->approved_at = now();
        $this->approved_amount = $this->approved_amount ?? $this->negotiated_amount ?? $this->proposed_amount;
        $this->save();

        if ($this->selection_status === null) {
            $this->notifyUsers(
                User::whereHas('roles', fn($q) => $q->where('name', 'Procurement Officer'))->get(),
                'Collect Artisan Quotes',
                "{$this->request_number} is approved. Add at least " . self::MIN_QUOTES . ' artisan quotes and send them to the MD.'
            );
        }

        return true;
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
        return $this->status === 'approved';
    }

    public function isRejected(): bool
    {
        return $this->status === 'rejected';
    }

    public function isContracted(): bool
    {
        return $this->status === 'contracted';
    }

    public function canCreateContract(): bool
    {
        return $this->isApproved()
            && in_array($this->selection_status, ['approved', 'not_required'], true)
            && !$this->contract()->exists();
    }

    // Calculated attributes
    public function getFinalAmountAttribute(): float
    {
        return $this->approved_amount ?? $this->negotiated_amount ?? $this->proposed_amount ?? 0;
    }

    // Badge helpers
    public function getStatusBadgeClassAttribute(): string
    {
        return match($this->status) {
            'approved' => 'success',
            'pending' => 'warning',
            'rejected' => 'danger',
            'contracted' => 'info',
            'draft' => 'secondary',
            default => 'secondary'
        };
    }

    // Scopes
    public function scopeForProject($query, $projectId)
    {
        return $query->where('project_id', $projectId);
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopePendingApproval($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeAvailableForContract($query)
    {
        return $query->where('status', 'approved')
            ->whereIn('selection_status', ['approved', 'not_required'])
            ->whereDoesntHave('contract');
    }
}
