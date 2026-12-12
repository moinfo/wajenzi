<?php

namespace App\Models;

use App\Models\Concerns\NotifiesFinance;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LaborContract extends Model
{
    use HasFactory, NotifiesFinance;

    public $incrementing = false;

    protected $table = 'labor_contracts';

    protected $fillable = [
        'id',
        'contract_number',
        'labor_request_id',
        'project_id',
        'artisan_id',
        'supervisor_id',
        'contract_date',
        'start_date',
        'end_date',
        'actual_end_date',
        'scope_of_work',
        'terms_conditions',
        'total_amount',
        'amount_paid',
        'balance_amount',
        'currency',
        'artisan_signature',
        'supervisor_signature',
        'company_signatory_id',
        'company_signature',
        'company_signed_at',
        'artisan_signed_at',
        'witness_name',
        'witness_signature',
        'witness_signed_at',
        'contract_file',
        'status',
        'notes'
    ];

    protected $casts = [
        'contract_date' => 'date',
        'start_date' => 'date',
        'end_date' => 'date',
        'actual_end_date' => 'date',
        'company_signed_at' => 'datetime',
        'artisan_signed_at' => 'datetime',
        'witness_signed_at' => 'datetime',
        'total_amount' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'balance_amount' => 'decimal:2'
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = (self::max('id') ?? 0) + 1;
            }
            if (empty($model->contract_number)) {
                $model->contract_number = self::generateContractNumber();
            }
            if (empty($model->contract_date)) {
                $model->contract_date = now();
            }
            // Whoever writes up the contract signs it for the company
            if (empty($model->company_signatory_id) && auth()->user()) {
                $model->signForCompany(auth()->user());
            }
        });

        static::saving(function ($model) {
            // Recalculate balance
            $model->balance_amount = $model->total_amount - $model->amount_paid;
        });

        // Signing activates the contract: finance now has payments to plan for
        static::updated(function ($model) {
            if ($model->wasChanged('status') && $model->status === 'active' && $model->getOriginal('status') === 'draft') {
                $model->notifyFinance(
                    'Labor Contract Active',
                    "{$model->contract_number} ({$model->artisan?->name}, {$model->currency} " . number_format($model->total_amount, 0) . ') is signed. Its payments will come to Finance.',
                    "labor/contracts/{$model->id}",
                    $model->id
                );
            }
        });
    }

    /**
     * Generate unique contract number: LC-YYYY-0001
     */
    public static function generateContractNumber(): string
    {
        $year = date('Y');
        $prefix = "LC-{$year}-";

        $lastContract = self::where('contract_number', 'like', "{$prefix}%")
            ->orderBy('contract_number', 'desc')
            ->first();

        if ($lastContract) {
            $lastNumber = (int) substr($lastContract->contract_number, -4);
            $newNumber = $lastNumber + 1;
        } else {
            $newNumber = 1;
        }

        return $prefix . str_pad($newNumber, 4, '0', STR_PAD_LEFT);
    }

    // Relationships
    public function laborRequest(): BelongsTo
    {
        return $this->belongsTo(LaborRequest::class, 'labor_request_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function artisan(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'artisan_id');
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    public function companySignatory(): BelongsTo
    {
        return $this->belongsTo(User::class, 'company_signatory_id');
    }

    public function paymentPhases(): HasMany
    {
        return $this->hasMany(LaborPaymentPhase::class, 'labor_contract_id')->orderBy('phase_number');
    }

    public function workLogs(): HasMany
    {
        return $this->hasMany(LaborWorkLog::class, 'labor_contract_id')->orderBy('log_date', 'desc');
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(LaborInspection::class, 'labor_contract_id')->orderBy('inspection_date', 'desc');
    }

    // Status helpers
    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isOnHold(): bool
    {
        return $this->status === 'on_hold';
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isTerminated(): bool
    {
        return $this->status === 'terminated';
    }

    public function isSigned(): bool
    {
        return $this->missingSignatures() === [];
    }

    /** What is still to be received before payments can move. */
    public function missingSignatures(): array
    {
        return array_keys(array_filter([
            'company signature and office stamp' => blank($this->company_signature),
            'artisan signature' => blank($this->artisan_signature),
            'witness name and signature' => blank($this->witness_signature) || blank($this->witness_name),
        ]));
    }

    // Takes effect only when the user has a signature on file; the caller saves
    public function signForCompany(User $user): void
    {
        $this->company_signatory_id = $user->id;
        if (filled($user->file)) {
            $this->company_signature = $user->file;
            $this->company_signed_at = now();
        }
    }

    /** The artisan and witness signed the old wording, so an edit asks them again. */
    public function clearPartySignatures(): void
    {
        $this->update([
            'artisan_signature' => null, 'artisan_signed_at' => null,
            'witness_name' => null, 'witness_signature' => null, 'witness_signed_at' => null,
        ]);
    }

    /** "Closed" once every phase is paid, "Closing" once the work has passed final inspection. */
    public function getClosingStageAttribute(): ?string
    {
        if ($this->paymentPhases->isNotEmpty() && $this->paymentPhases->every->isPaid()) {
            return 'Closed';
        }

        return $this->isCompleted() ? 'Closing' : null;
    }

    // Calculated attributes
    public function getPaymentProgressAttribute(): float
    {
        if ($this->total_amount <= 0) {
            return 0;
        }
        return ($this->amount_paid / $this->total_amount) * 100;
    }

    public function getLatestProgressAttribute(): float
    {
        $latestLog = $this->workLogs()->latest('log_date')->first();
        return $latestLog ? $latestLog->progress_percentage ?? 0 : 0;
    }

    public function getDaysRemainingAttribute(): int
    {
        if (!$this->end_date) {
            return 0;
        }
        return (int) max(0, now()->diffInDays($this->end_date, false));
    }

    public function getDaysOverdueAttribute(): int
    {
        if (!$this->end_date || $this->isCompleted()) {
            return 0;
        }
        return (int) max(0, $this->end_date->diffInDays(now(), false));
    }

    // Badge helpers
    public function getStatusBadgeClassAttribute(): string
    {
        return match($this->status) {
            'active' => 'success',
            'on_hold' => 'warning',
            'completed' => 'info',
            'terminated' => 'danger',
            'draft' => 'secondary',
            default => 'secondary'
        };
    }

    /**
     * Update payment amounts after a phase is paid
     */
    public function updatePaymentTotals(): void
    {
        $this->amount_paid = $this->paymentPhases()
            ->where('status', 'paid')
            ->sum('amount');
        $this->balance_amount = $this->total_amount - $this->amount_paid;
        $this->save();
    }

    /**
     * Create default payment phases for contract
     */
    public function createDefaultPaymentPhases(): void
    {
        $defaultPhases = [
            ['phase_number' => 1, 'phase_name' => 'Maandalizi', 'percentage' => 20, 'milestone_description' => 'Mkataba umesainiwa na kazi imeanza'],
            ['phase_number' => 2, 'phase_name' => 'Maendeleo', 'percentage' => 30, 'milestone_description' => 'Kazi imefikia 50%'],
            ['phase_number' => 3, 'phase_name' => 'Karibu Kukamilika', 'percentage' => 30, 'milestone_description' => 'Kazi imefikia 90%'],
            ['phase_number' => 4, 'phase_name' => 'Mwisho', 'percentage' => 20, 'milestone_description' => 'Ukaguzi wa mwisho umeidhinishwa'],
        ];

        foreach ($defaultPhases as $phase) {
            $this->paymentPhases()->create([
                'phase_number' => $phase['phase_number'],
                'phase_name' => $phase['phase_name'],
                'percentage' => $phase['percentage'],
                'amount' => ($phase['percentage'] / 100) * $this->total_amount,
                'milestone_description' => $phase['milestone_description'],
                'status' => 'pending'
            ]);
        }
    }

    // Scopes
    public function scopeForProject($query, $projectId)
    {
        return $query->where('project_id', $projectId);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function scopeWithBalance($query)
    {
        return $query->where('balance_amount', '>', 0);
    }
}
