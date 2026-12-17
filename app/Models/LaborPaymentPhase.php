<?php

namespace App\Models;

use App\Models\Concerns\NotifiesFinance;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LaborPaymentPhase extends Model
{
    use HasFactory, NotifiesFinance;

    protected $table = 'labor_payment_phases';

    protected $fillable = [
        'labor_contract_id',
        'phase_number',
        'phase_name',
        'description',
        'percentage',
        'amount',
        'due_date',
        'milestone_description',
        'status',
        'paid_at',
        'requested_at',
        'approved_at',
        'paid_by',
        'payment_reference',
        'payment_proof',
        'notes'
    ];

    protected $casts = [
        'percentage' => 'decimal:2',
        'amount' => 'decimal:2',
        'due_date' => 'date',
        'paid_at' => 'datetime',
        'requested_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Stamp the day each stage happened, whichever path moves the status
        static::saving(function (LaborPaymentPhase $phase) {
            if ($phase->isDirty('status')) {
                if ($phase->status === 'due') {
                    $phase->requested_at = now();
                } elseif ($phase->status === 'approved') {
                    $phase->approved_at = now();
                }
            }
        });

        static::updated(function (LaborPaymentPhase $phase) {
            if (!$phase->wasChanged('status')) {
                return;
            }
            $contract = $phase->contract;
            $what = "{$contract->currency} " . number_format($phase->amount, 0) . " ({$phase->phase_name}) on {$contract->contract_number}";

            if ($phase->status === 'due') {
                $phase->notifyRole('Managing Director', 'Labor Payment Waiting for Approval',
                    "Procurement requested payment of {$what}. Check the work log and inspection, then approve.", "labor/contracts/{$contract->id}", $contract->id);
            }
            if ($phase->status === 'paid') {
                $phase->notifyRole('Procurement Officer', 'Labor Payment Paid',
                    "Finance has paid {$what}.", "labor/contracts/{$contract->id}", $contract->id);
            }
            if ($phase->status === 'approved') {
                $contract = $phase->contract;
                $phase->notifyFinance(
                    'Labor Payment Ready',
                    "Pay {$contract->currency} " . number_format($phase->amount, 0) . ' (' . ($phase->percentage + 0) . "%, {$phase->phase_name}) on {$contract->contract_number} to {$contract->artisan?->name}.",
                    "labor/payments/{$phase->id}/process",
                    $phase->id
                );
            }
        });
    }

    // Relationships
    public function contract(): BelongsTo
    {
        return $this->belongsTo(LaborContract::class, 'labor_contract_id');
    }

    public function paidByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(LaborInspection::class, 'payment_phase_id');
    }

    // Status helpers
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isDue(): bool
    {
        return $this->status === 'due';
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    public function isHeld(): bool
    {
        return $this->status === 'held';
    }

    /** Work done (%) this payment is released at: this phase and every phase before it. */
    public function requiredProgress(): float
    {
        return (float) static::where('labor_contract_id', $this->labor_contract_id)
            ->where('phase_number', '<=', $this->phase_number)->sum('percentage');
    }

    /** Work done (%) the site engineer last reported in a work log. */
    public function reportedProgress(): float
    {
        $log = $this->contract->workLogs()->reorder()->orderByDesc('log_date')->orderByDesc('id')->first();

        return (float) ($log?->progress_percentage ?? 0);
    }

    /** Money follows work: a phase is released only once the reported work covers its share. */
    public function progressReached(): bool
    {
        return $this->phase_number <= 1 || $this->reportedProgress() + 0.0001 >= $this->requiredProgress();
    }

    /** Why the MD cannot approve this payment yet, or null when nothing is missing. */
    public function approvalBlocker(): ?string
    {
        $missing = $this->contract->missingSignatures();
        if ($missing) {
            return 'Contract is missing: ' . implode(', ', $missing) . '.';
        }

        // The first payment is mobilization; every later one is earned by work done
        if ($this->phase_number > 1) {
            if (!$this->contract->workLogs()->exists()) {
                return 'Add a work log first.';
            }
            if (!$this->progressReached()) {
                return 'Work is at ' . ($this->reportedProgress() + 0) . '%; this payment needs ' . ($this->requiredProgress() + 0) . '%.';
            }
            if (!$this->inspections()->whereIn('status', ['pending', 'verified', 'approved'])->where('result', 'pass')->exists()) {
                return 'A passed inspection for this phase is needed.';
            }
        }

        return null;
    }

    public function canBeApproved(): bool
    {
        return $this->status === 'due' && $this->approvalBlocker() === null;
    }

    public function canBePaid(): bool
    {
        return $this->status === 'approved' && $this->contract->isSigned();
    }

    /** Passed inspection and signed contract, but Procurement has not asked for the money yet. */
    public function awaitingProcurement(): bool
    {
        return $this->isPending() && $this->phase_number > 1 && !$this->isHeld()
            && $this->contract->isSigned()
            && $this->progressReached()
            && $this->inspections()->whereIn('status', ['pending', 'verified', 'approved'])->where('result', 'pass')->exists();
    }

    public static function userCanRequest($user): bool
    {
        return (bool) $user?->roles->pluck('name')->intersect(['Procurement Officer', 'System Administrator'])->isNotEmpty();
    }

    /** Roles that record the work: work logs and inspections. */
    public static function userCanRecordWork($user): bool
    {
        return (bool) $user?->roles->pluck('name')->intersect(['Site Supervisor', 'Civil Engineer', 'Service Engineer', 'System Administrator'])->isNotEmpty();
    }

    public function notifyProcurementToReview($completion): void
    {
        $contract = $this->contract;
        $this->notifyRole('Procurement Officer', 'Labor Work Ready for Payment Request',
            "{$contract->contract_number}: {$this->phase_name} passed inspection ({$completion}% complete). Review the work and request payment.",
            "labor/contracts/{$contract->id}", $contract->id);
    }

    /** Procurement reviewed the work and asks for the payment. */
    public function requestPayment(): bool
    {
        if (!$this->awaitingProcurement()) {
            return false;
        }
        $this->status = 'due';
        return $this->save();
    }

    public static function userCanApprove($user): bool
    {
        return (bool) $user?->roles->pluck('name')->intersect(['Managing Director', 'System Administrator'])->isNotEmpty();
    }

    public static function userCanPay($user): bool
    {
        return (bool) $user?->roles->pluck('name')->intersect(['Accountant', 'System Administrator'])->isNotEmpty();
    }

    /** Where the payment stands, in words. */
    public function getStageHintAttribute(): string
    {
        if ($this->isWorkRejected()) {
            return $this->isHeld() ? ($this->notes ?: 'On hold') : 'Inspection did not pass';
        }

        return match ($this->status) {
            'pending' => $this->phase_number > 1
                ? ($this->awaitingProcurement() ? 'Waiting for Procurement to review and request payment'
                    : (!$this->progressReached() && $this->contract->workLogs()->exists()
                        ? 'Work at ' . ($this->reportedProgress() + 0) . '%, needs ' . ($this->requiredProgress() + 0) . '% to release this payment'
                        : 'Waiting for work log and inspection'))
                : 'Waiting for signatures',
            'due' => 'Waiting for MD approval',
            'approved' => 'Waiting for Finance payment',
            'paid' => 'Paid by Finance',
            default => '',
        };
    }

    // Badge helpers
    public function getStatusBadgeClassAttribute(): string
    {
        return match($this->status_label) {
            'Approved for Payment' => 'info',
            'Payment Pending' => 'warning',
            'Paid' => 'success',
            'Rejected' => 'danger',
            default => 'secondary'
        };
    }

    /** The payment status as people read it. */
    public function getStatusLabelAttribute(): string
    {
        if ($this->isWorkRejected()) {
            return 'Rejected';
        }

        return match ($this->status) {
            'due' => 'Approved for Payment',
            'approved' => 'Payment Pending',
            'paid' => 'Paid',
            default => 'Pending Verification',
        };
    }

    /** Held by the MD, or the latest inspection of an unverified phase did not pass. */
    public function isWorkRejected(): bool
    {
        if ($this->isHeld()) {
            return true;
        }
        if (!$this->isPending()) {
            return false;
        }
        $latest = $this->inspections()->latest('id')->first();

        return $latest && ($latest->status === 'rejected' || $latest->result === 'fail');
    }

    /** Where a held phase goes back to: only verified work is ready for payment. */
    public function releaseStatus(): string
    {
        $verified = $this->phase_number > 1
            ? $this->progressReached() && $this->inspections()->whereIn('status', ['pending', 'verified', 'approved'])->where('result', 'pass')->exists()
            : $this->contract->isSigned();

        return $verified ? 'due' : 'pending';
    }

    /**
     * Mark phase as due (typically after inspection passes)
     */
    public function markAsDue(): bool
    {
        if (!$this->isPending()) {
            return false;
        }

        $this->status = 'due';
        return $this->save();
    }

    /**
     * Approve the payment phase
     */
    public function approve(): bool
    {
        if (!$this->canBeApproved()) {
            return false;
        }

        $this->status = 'approved';
        return $this->save();
    }

    /**
     * Process payment for this phase
     */
    public function processPayment(string $paymentReference, ?string $notes = null, ?string $proof = null): bool
    {
        if (!$this->canBePaid()) {
            return false;
        }

        $this->status = 'paid';
        $this->paid_at = now();
        $this->paid_by = auth()->id();
        $this->payment_reference = $paymentReference;
        $this->payment_proof = $proof;
        if ($notes) {
            $this->notes = $notes;
        }
        $saved = $this->save();

        // Update contract payment totals
        if ($saved) {
            $this->contract->updatePaymentTotals();
            $this->closeContractWhenFullyPaid();
        }

        return $saved;
    }

    private function closeContractWhenFullyPaid(): void
    {
        $contract = $this->contract;
        if ($contract->paymentPhases()->where('status', '!=', 'paid')->exists()) {
            return;
        }

        $contract->update(['status' => 'completed', 'actual_end_date' => $contract->actual_end_date ?? now()]);
        foreach (['Procurement Officer', 'Managing Director'] as $role) {
            $this->notifyRole($role, 'Labor Contract Closed',
                "{$contract->contract_number} is fully paid and closed.", "labor/contracts/{$contract->id}", $contract->id);
        }
    }

    /**
     * Put payment on hold
     */
    public function putOnHold(?string $reason = null): bool
    {
        $this->status = 'held';
        if ($reason) {
            $this->notes = $reason;
        }
        return $this->save();
    }

    // Scopes
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeDue($query)
    {
        return $query->where('status', 'due');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopePaid($query)
    {
        return $query->where('status', 'paid');
    }

    public function scopeUnpaid($query)
    {
        return $query->whereIn('status', ['pending', 'due', 'approved', 'held']);
    }
}
