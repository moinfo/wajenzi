<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Services\SitePaymentLedger;
use Illuminate\Http\Request;

class SitePaymentSummaryController extends Controller
{
    public const PERMISSION = 'Site Payment Summary';

    public function index(Request $request, SitePaymentLedger $ledger)
    {
        abort_unless($request->user()->can(self::PERMISSION), 403);

        $names = Site::pluck('name', 'id');
        $sites = $ledger->rows()->groupBy('site_id')
            ->map(fn ($rows, $id) => ['id' => $id, 'name' => $names[$id] ?? 'No site assigned']
                + SitePaymentLedger::totals($rows))
            ->sortByDesc('outstanding')
            ->values();

        return view('pages.procurement.site_payment_summary', ['sites' => $sites]);
    }

    /** One site: material and labour, paid and pending, details and daily payments. */
    public function show(Request $request, SitePaymentLedger $ledger, $siteId)
    {
        abort_unless($request->user()->can(self::PERMISSION), 403);

        $site = $siteId ? Site::findOrFail($siteId) : null;
        $filters = $request->validate([
            'category' => 'nullable|in:material,labour',
            'state' => 'nullable|in:paid,pending,unverified,rejected',
            'source' => 'nullable|in:' . implode(',', array_keys(SitePaymentLedger::SOURCES)),
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
        ]);

        $all = $ledger->rows()->where('site_id', (int) $siteId);
        $rows = $all
            ->when($filters['category'] ?? null, fn ($set, $value) => $set->where('category', $value))
            ->when($filters['state'] ?? null, fn ($set, $value) => $set->where('state', $value))
            ->when($filters['source'] ?? null, fn ($set, $value) => $set->where('source', $value))
            ->sortBy(fn ($row) => [$row['state'] === 'paid', $row['number']])
            ->values();

        // Daily payments: what was actually paid on each day
        $day = fn ($row) => \Carbon\Carbon::parse($row['paid_date'])->toDateString();
        $daily = $rows->filter(fn ($row) => $row['state'] === 'paid' && $row['paid_date'])
            ->filter(fn ($row) => (empty($filters['from']) || $day($row) >= $filters['from'])
                && (empty($filters['to']) || $day($row) <= $filters['to']))
            ->groupBy($day)
            ->sortKeysDesc();

        return view('pages.procurement.site_payment_summary_site', [
            'siteName' => $site?->name ?? 'No site assigned',
            'siteId' => (int) $siteId,
            'rows' => $rows,
            'daily' => $daily,
            'totals' => SitePaymentLedger::totals($all),
            'filters' => $filters,
        ]);
    }
}
