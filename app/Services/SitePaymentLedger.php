<?php

namespace App\Services;

use App\Models\LaborContract;
use App\Models\Purchase;
use App\Models\Site;
use App\Models\SitePaymentRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Every material and labour payment that has been through its approval process,
 * read from where it is recorded: approved purchase orders, signed labour
 * contracts and approved site payment requests. Nothing is stored twice.
 *
 * Row states: paid, pending (ready for payment), unverified (labour not yet
 * verified) and rejected.
 */
class SitePaymentLedger
{
    public const SOURCES = [
        'purchase' => 'Purchase Order',
        'contract' => 'Labour Contract',
        'daily' => 'Daily Payment',
    ];

    private array $soleSites = [];

    public function rows(): Collection
    {
        return $this->purchases()->concat($this->labour())->concat($this->dailyPayments())->values();
    }

    /** Totals of one site's rows: what is committed, paid and still owed. */
    public static function totals(Collection $rows): array
    {
        $sum = fn (Collection $set) => round((float) $set->sum('amount'), 2);
        $paid = $rows->where('state', 'paid');

        return [
            'material' => $sum($rows->where('category', 'material')),
            'labour' => $sum($rows->where('category', 'labour')),
            'total' => $sum($rows),
            'paid' => $sum($paid),
            'pending' => $sum($rows->where('state', 'pending')),
            'outstanding' => round($sum($rows) - $sum($paid), 2),
        ];
    }

    private function siteFor($siteId, $projectId): int
    {
        if ($siteId) {
            return (int) $siteId;
        }
        if (!$projectId) {
            return 0;
        }

        return $this->soleSites[$projectId] ??= (int) Site::soleIdFor($projectId);
    }

    private function purchases(): Collection
    {
        return Purchase::with(['materialRequest', 'supplier', 'purchaseItems'])
            ->whereRaw("UPPER(status) = 'APPROVED'")
            ->get()
            ->map(function (Purchase $po) {
                $paid = in_array(strtolower((string) $po->payment_status), ['paid', 'closed'], true);

                return [
                    'site_id' => $this->siteFor($po->materialRequest?->site_id, $po->project_id),
                    'category' => 'material',
                    'source' => 'purchase',
                    'number' => $po->document_number ?: "PO #{$po->id}",
                    'link' => route('purchase_order.pdf', $po->id),
                    'payee' => $po->supplier?->name,
                    'description' => Str::limit($po->purchaseItems->pluck('description')->filter()->implode(', '), 80),
                    'amount' => (float) $po->total_amount,
                    'state' => $paid ? 'paid' : 'pending',
                    'status' => $paid ? 'Paid' : 'Payment Pending',
                    'stage' => $paid ? null : 'Waiting for Finance payment',
                    'date' => $po->date ?: $po->created_at,
                    'paid_date' => $paid ? $po->payment_date : null,
                    'reference' => $po->payment_reference,
                    'proof' => $po->payment_attachment_url,
                    'pay_link' => $paid ? null : route('purchase_order.record_payment', $po->id),
                ];
            });
    }

    private function labour(): Collection
    {
        return LaborContract::with(['artisan', 'laborRequest', 'paymentPhases'])
            ->where('status', '!=', 'draft')
            ->get()
            ->flatMap(fn (LaborContract $contract) => $contract->paymentPhases
                // A terminated contract owes nothing beyond what was already paid
                ->filter(fn ($phase) => $phase->isPaid() || !$contract->isTerminated())
                ->map(function ($phase) use ($contract) {
                    $phase->setRelation('contract', $contract);
                    $state = match (true) {
                        $phase->isPaid() => 'paid',
                        $phase->isWorkRejected() => 'rejected',
                        $phase->isDue(), $phase->isApproved() => 'pending',
                        default => 'unverified',
                    };

                    return [
                        'site_id' => $this->siteFor($contract->laborRequest?->site_id, $contract->project_id),
                        'category' => 'labour',
                        'source' => 'contract',
                        'number' => $contract->contract_number,
                        'link' => route('labor.contracts.show', $contract->id),
                        'payee' => $contract->artisan?->name,
                        'description' => "Phase {$phase->phase_number}: {$phase->phase_name} (" . ($phase->percentage + 0) . '%)',
                        'amount' => (float) $phase->amount,
                        'state' => $state,
                        'status' => $phase->status_label,
                        'stage' => $phase->isPaid() ? null : $phase->stage_hint,
                        'date' => $contract->contract_date,
                        'paid_date' => $phase->paid_at,
                        'reference' => $phase->payment_reference,
                        'proof' => $phase->payment_proof ? asset($phase->payment_proof) : null,
                        'pay_link' => $phase->isApproved() ? route('labor.payments.process.form', $phase->id) : null,
                    ];
                }));
    }

    // Requests still waiting for approval have not been through the process yet
    private function dailyPayments(): Collection
    {
        return SitePaymentRequest::with('lines')
            ->whereIn('status', [SitePaymentRequest::STATUS_APPROVED, SitePaymentRequest::STATUS_PAID])
            ->get()
            ->flatMap(function (SitePaymentRequest $request) {
                $paid = $request->status === SitePaymentRequest::STATUS_PAID;

                return $request->lines->map(fn ($line) => [
                    'site_id' => $this->siteFor($request->site_id, $request->project_id),
                    'category' => $line->category,
                    'source' => 'daily',
                    'number' => $request->request_number,
                    'link' => route('site_paylog.requests.show', $request->id),
                    'payee' => $line->payee_name,
                    'description' => Str::limit((string) $line->reason, 80),
                    'amount' => (float) $line->amount,
                    'state' => $paid ? 'paid' : 'pending',
                    'status' => $paid ? 'Paid' : 'Payment Pending',
                    'stage' => $paid ? null : 'Waiting for Finance payment',
                    'date' => $request->payment_date,
                    'paid_date' => $paid ? $request->paid_date : null,
                    'reference' => $request->payment_reference,
                    'proof' => $request->payment_slip ? asset($request->payment_slip) : null,
                    'pay_link' => $paid ? null : route('site_paylog.requests.show', $request->id),
                ]);
            });
    }
}
