@extends('layouts.backend')

@section('content')

    <div class="container-fluid">
        <div class="content">
            <div class="content-heading">Reports
                <small>System usage per member — who is doing what, and where</small>
            </div>
            <div>
                <div class="block block-themed">
                    <div class="block-header bg-wajenzi-gradient">
                        <h3 class="block-title">System Usage Report</h3>
                    </div>
                    <div class="block-content">
                        <div class="row no-print m-t-10">
                            <div class="class col-md-12">
                                <div class="class card-box">
                                    <form name="usage_report_search" action="{{ route('reports_system_usage_report') }}" id="filter-form" method="post" autocomplete="off">
                                        @csrf
                                        <div class="row">
                                            <div class="class col-md-3">
                                                <div class="input-group mb-3">
                                                    <div class="input-group-prepend">
                                                        <span class="input-group-text">Year</span>
                                                    </div>
                                                    <select name="year" id="year" class="form-control">
                                                        @for ($y = now()->year; $y >= now()->year - 3; $y--)
                                                            <option value="{{ $y }}" @selected($y == $selectedYear)>{{ $y }}</option>
                                                        @endfor
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="class col-md-3">
                                                <div class="input-group mb-3">
                                                    <div class="input-group-prepend">
                                                        <span class="input-group-text">End Month</span>
                                                    </div>
                                                    <select name="month" id="month" class="form-control">
                                                        @php
                                                            $monthNames = [1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'];
                                                        @endphp
                                                        @foreach ($monthNames as $num => $label)
                                                            <option value="{{ $num }}" @selected($num == $selectedMonth)>{{ $label }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="class col-md-2">
                                                <button type="submit" name="submit" class="btn btn-sm btn-primary">Show</button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <div class="row m-b-10">
                            <div class="col-md-3">
                                <div class="card-box text-center">
                                    <h3 class="m-b-0">{{ $summary->where('total', '>', 0)->count() }}</h3>
                                    <small class="text-muted">Members Using the System</small>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card-box text-center">
                                    <h3 class="m-b-0">{{ $summary->where('total', 0)->count() }}</h3>
                                    <small class="text-muted">Members Not Using the System</small>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card-box text-center">
                                    <h3 class="m-b-0">{{ number_format($summary->sum('total')) }}</h3>
                                    <small class="text-muted">Total Recorded Activity</small>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card-box text-center">
                                    <h3 class="m-b-0">{{ $startDate->format('M Y') }} &ndash; {{ $endDate->format('M Y') }}</h3>
                                    <small class="text-muted">Period</small>
                                </div>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-bordered table-striped table-vcenter js-dataTable-full">
                                <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Department</th>
                                    <th>Role(s)</th>
                                    <th class="text-right">Total Activity</th>
                                    <th class="text-right">Modules Used</th>
                                    <th>Top Module (Where)</th>
                                    <th>Last Activity</th>
                                    <th>Details</th>
                                </tr>
                                </thead>
                                <tbody>
                                @forelse ($summary as $row)
                                    <tr>
                                        <td>{{ $row['user']->name }}</td>
                                        <td>{{ $row['user']->department->name ?? '—' }}</td>
                                        <td>{{ $row['user']->roles->pluck('name')->implode(', ') ?: '—' }}</td>
                                        <td class="text-right"><strong>{{ number_format($row['total']) }}</strong></td>
                                        <td class="text-right">{{ $row['module_count'] }}</td>
                                        <td>{{ $row['top_module'] ?? '—' }}</td>
                                        <td>{{ $row['last_at'] ? \Carbon\Carbon::parse($row['last_at'])->format('d M Y') : '—' }}</td>
                                        <td>
                                            @if ($row['module_count'] > 0)
                                                <button type="button" class="btn btn-xs btn-primary js-view-breakdown"
                                                        data-name="{{ $row['user']->name }}"
                                                        data-modules='@json($row['modules'])'>
                                                    View
                                                </button>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" class="text-center text-muted">No users found.</td>
                                    </tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>

                        <p class="text-muted" style="font-size:12px">
                            Activity is counted from records each member personally created or acted on (not generic page views), across modules whose records are directly attributable to a user account, for the 6 months ending {{ $endDate->format('M Y') }}. Some back-office modules (Payroll, most of HR) and system-wide tools (SMS) store the actor by staff record or not at all, so they can't be attributed to an individual user here — a member showing low or zero activity may still be working through those areas, or primarily on the mobile app.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Module breakdown modal -->
    <div class="modal fade" id="breakdownModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="breakdownModalTitle">Module Breakdown</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <table class="table table-sm">
                        <thead>
                        <tr>
                            <th>Module</th>
                            <th class="text-right">Records</th>
                        </tr>
                        </thead>
                        <tbody id="breakdownModalBody"></tbody>
                    </table>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('.js-view-breakdown').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var modules = JSON.parse(this.getAttribute('data-modules'));
                    var name = this.getAttribute('data-name');
                    document.getElementById('breakdownModalTitle').textContent = name + ' — Module Breakdown';
                    var rows = '';
                    Object.keys(modules).forEach(function (m) {
                        rows += '<tr><td>' + m + '</td><td class="text-right">' + modules[m] + '</td></tr>';
                    });
                    document.getElementById('breakdownModalBody').innerHTML = rows;
                    $('#breakdownModal').modal('show');
                });
            });
        });
    </script>

@endsection
