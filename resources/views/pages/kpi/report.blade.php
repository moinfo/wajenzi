@extends('layouts.backend')

@section('content')
<style>
.kpi-card { background:#fff; border-radius:12px; border:1px solid #eef0f3; box-shadow:0 1px 4px rgba(0,0,0,.06); }
.kpi-tabs { display:flex; gap:6px; padding:6px; background:#f1f5f9; border-radius:10px; margin-bottom:16px; width:fit-content; }
.kpi-tab { padding:8px 16px; border-radius:8px; font-size:13px; font-weight:600; color:#64748b; text-decoration:none; cursor:pointer; }
.kpi-tab.active { background:#fff; color:#1a2332; box-shadow:0 1px 3px rgba(0,0,0,.08); }

.kpi-table { width:100%; border-collapse:collapse; }
.kpi-table thead th { background:#1a2332; color:#fff; font-size:10.5px; font-weight:700; text-transform:uppercase; letter-spacing:.5px; padding:11px 12px; white-space:nowrap; }
.kpi-table tbody tr { border-bottom:1px solid #f3f4f6; transition:background .15s; }
.kpi-table tbody tr:hover { background:#fafbfc; }
.kpi-table td { padding:12px; font-size:13px; color:#1a2332; vertical-align:middle; }
.kpi-num { font-weight:700; color:#1BC5BD; text-decoration:none; }

.kpi-status { display:inline-block; padding:3px 10px; border-radius:20px; font-size:10.5px; font-weight:700; text-transform:uppercase; letter-spacing:.5px; white-space:nowrap; }
.s-draft               { background:#f1f5f9; color:#64748b; }
.s-self_submitted      { background:#dbeafe; color:#1d4ed8; }
.s-supervisor_reviewed { background:#fef3c7; color:#92400e; }
.s-md_reviewed         { background:#e9d5ff; color:#6b21a8; }
.s-completed           { background:#dcfce7; color:#166534; }
.s-rejected            { background:#fee2e2; color:#b91c1c; }
.s-returned            { background:#fed7aa; color:#9a3412; }

.kpi-score { font-weight:700; font-variant-numeric:tabular-nums; }
.kpi-grade { font-size:10px; color:#8a92a6; margin-top:2px; }
.kpi-empty { padding:48px 20px; text-align:center; color:#cbd5e1; }

.kpi-stat { background:#fff; border-radius:12px; border:1px solid #eef0f3; padding:16px 18px; text-align:center; }
.kpi-stat h3 { margin:0; font-size:22px; font-weight:800; color:#1a2332; font-variant-numeric:tabular-nums; }
.kpi-stat small { font-size:11.5px; color:#8a92a6; }

.kpi-filter-form select { font-size:13px; padding:6px 10px; border-radius:8px; border:1px solid #e0e2e7; }
</style>

<div class="container-fluid" style="padding:24px 28px;">

    <div class="d-flex align-items-center justify-content-between mb-4">
        <div>
            <h2 style="font-size:22px; font-weight:800; color:#1a2332; margin:0;">
                <i class="fa fa-chart-bar" style="color:#1BC5BD;"></i> Performance Scores Report
            </h2>
            <p style="margin:4px 0 0; font-size:13px; color:#8a92a6;">
                Who scored what — across the selected period.
            </p>
        </div>
        <a href="{{ route('performance.index', ['tab' => 'all']) }}"
           style="background:#f3f4f6; color:#475569; padding:8px 18px; border-radius:8px; text-decoration:none; font-weight:700; font-size:13px;">
            <i class="fa fa-arrow-left"></i> Back to Reviews
        </a>
    </div>

    <div class="kpi-tabs">
        <a href="{{ route('performance.index', ['tab' => 'mine']) }}" class="kpi-tab">My Reviews</a>
        <a href="{{ route('performance.index', ['tab' => 'awaiting']) }}" class="kpi-tab">Awaiting My Review</a>
        <a href="{{ route('performance.index', ['tab' => 'all']) }}" class="kpi-tab">All Reviews</a>
        <a href="{{ route('performance.report') }}" class="kpi-tab active">Scores Report</a>
    </div>

    <div class="kpi-card" style="padding:16px 18px; margin-bottom:18px;">
        <form class="kpi-filter-form d-flex align-items-center" style="gap:10px; flex-wrap:wrap;" method="GET" action="{{ route('performance.report') }}">
            <div>
                <label style="font-size:11px; color:#8a92a6; display:block; margin-bottom:3px;">Year</label>
                <select name="year">
                    @for ($y = now()->year; $y >= now()->year - 3; $y--)
                        <option value="{{ $y }}" @selected($y == $selectedYear)>{{ $y }}</option>
                    @endfor
                </select>
            </div>
            <div>
                <label style="font-size:11px; color:#8a92a6; display:block; margin-bottom:3px;">End Month</label>
                <select name="month">
                    @php $monthNames = [1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December']; @endphp
                    @foreach ($monthNames as $num => $label)
                        <option value="{{ $num }}" @selected($num == $selectedMonth)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label style="font-size:11px; color:#8a92a6; display:block; margin-bottom:3px;">Window</label>
                <select name="months">
                    <option value="1"  @selected($selectedMonths == 1)>This month only</option>
                    <option value="3"  @selected($selectedMonths == 3)>Last 3 months</option>
                    <option value="6"  @selected($selectedMonths == 6)>Last 6 months</option>
                    <option value="12" @selected($selectedMonths == 12)>Last 12 months</option>
                </select>
            </div>
            <div style="align-self:flex-end;">
                <button type="submit" style="background:#1BC5BD; color:#fff; border:none; padding:7px 18px; border-radius:8px; font-weight:700; font-size:13px;">Show</button>
            </div>
        </form>
    </div>

    <div class="row m-b-10">
        <div class="col-md-3">
            <div class="kpi-stat">
                <h3>{{ $byEmployee->count() }}</h3>
                <small>Employees Scored</small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="kpi-stat">
                <h3>{{ $reviews->count() }}</h3>
                <small>Scored Reviews</small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="kpi-stat">
                <h3>{{ $reviews->count() ? number_format($reviews->avg('total_overall_score'), 1) . '%' : '—' }}</h3>
                <small>Average Score</small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="kpi-stat">
                <h3 style="font-size:15px;">{{ $startDate->format('M Y') }} &ndash; {{ $endDate->format('M Y') }}</h3>
                <small>Period</small>
            </div>
        </div>
    </div>

    <div class="kpi-card mb-4">
        <div style="padding:14px 18px; border-bottom:1px solid #f0f0f0;">
            <h3 style="margin:0; font-size:14px; font-weight:800; color:#1a2332;">Ranked by Average Score</h3>
        </div>
        <table class="kpi-table">
            <thead>
                <tr>
                    <th style="width:40px;">#</th>
                    <th>Employee</th>
                    <th>Department</th>
                    <th style="text-align:right;">Reviews Scored</th>
                    <th style="text-align:right;">Average Score</th>
                    <th style="text-align:right;">Best Score</th>
                </tr>
            </thead>
            <tbody>
                @forelse($byEmployee as $i => $row)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ $row['employee']->name ?? '—' }}</td>
                        <td>{{ $row['department'] }}</td>
                        <td style="text-align:right;">{{ $row['count'] }}</td>
                        <td style="text-align:right;" class="kpi-score">{{ number_format($row['average'], 1) }}%</td>
                        <td style="text-align:right;">{{ number_format($row['best'], 1) }}%</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="kpi-empty">
                        <i class="fa fa-inbox fa-2x mb-2" style="display:block;"></i>
                        <p style="margin:0; font-size:14px;">No scored reviews in this period.</p>
                    </div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="kpi-card">
        <div style="padding:14px 18px; border-bottom:1px solid #f0f0f0;">
            <h3 style="margin:0; font-size:14px; font-weight:800; color:#1a2332;">All Scored Reviews — Detail</h3>
        </div>
        <table class="kpi-table">
            <thead>
                <tr>
                    <th>Employee</th>
                    <th>Department</th>
                    <th>Template</th>
                    <th>Period</th>
                    <th>Status</th>
                    <th style="text-align:right;">Score / Grade</th>
                    <th style="width:60px;"></th>
                </tr>
            </thead>
            <tbody>
                @forelse($reviews as $r)
                    <tr>
                        <td>{{ $r->employee->name ?? '—' }}</td>
                        <td>{{ $r->employee->department->name ?? '—' }}</td>
                        <td>{{ $r->template->name ?? '—' }}</td>
                        <td>{{ $r->period_label }}</td>
                        <td><span class="kpi-status s-{{ $r->status }}">{{ ucfirst(str_replace('_',' ',$r->status)) }}</span></td>
                        <td style="text-align:right;">
                            <div class="kpi-score">{{ number_format($r->total_overall_score, 1) }}%</div>
                            <div class="kpi-grade">{{ $r->grade_label }}</div>
                        </td>
                        <td><a href="{{ route('performance.show', $r) }}" class="kpi-num">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="kpi-empty">
                        <i class="fa fa-inbox fa-2x mb-2" style="display:block;"></i>
                        <p style="margin:0; font-size:14px;">No scored reviews in this period.</p>
                    </div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
