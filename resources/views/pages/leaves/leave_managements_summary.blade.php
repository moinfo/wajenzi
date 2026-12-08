@extends('layouts.backend')

@section('content')

    <div class="container-fluid">
        <div class="content">
            <div class="content-heading">Leave Management
                <small>Leave summary per employee, per month</small>
            </div>
            <div>
                <div class="block block-themed">
                    <div class="block-header bg-wajenzi-gradient">
                        <h3 class="block-title">Leave Summary (6 Months)</h3>
                    </div>
                    <div class="block-content">
                        <div class="row no-print m-t-10">
                            <div class="class col-md-12">
                                <div class="class card-box">
                                    <form name="leave_summary_search" action="{{ route('leave_managements_summary') }}" id="filter-form" method="post" autocomplete="off">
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
                                            <div class="class col-md-4 text-right">
                                                <a href="{{ route('leave_managements') }}" class="btn btn-sm btn-default">&larr; Back to Leave Requests</a>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <div class="row m-b-10">
                            <div class="col-md-3">
                                <div class="card-box text-center">
                                    <h3 class="m-b-0">{{ number_format(array_sum($monthTotals)) }}</h3>
                                    <small class="text-muted">Total Leave Days</small>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card-box text-center">
                                    <h3 class="m-b-0">{{ count($summary) }}</h3>
                                    <small class="text-muted">Employees Who Took Leave</small>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="card-box text-center">
                                    <h3 class="m-b-0">{{ count($summary) ? number_format(array_sum($monthTotals) / count($summary), 1) : 0 }}</h3>
                                    <small class="text-muted">Average Days per Employee</small>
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
                            <table class="table table-bordered table-striped table-vcenter js-dataTable-full" data-ordering="false">
                                <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Department</th>
                                    @foreach ($months as $label)
                                        <th class="text-right">{{ $label }}</th>
                                    @endforeach
                                    <th class="text-right">Total</th>
                                </tr>
                                </thead>
                                <tbody>
                                @forelse ($summary as $row)
                                    <tr>
                                        <td>{{ $row['user']->name }}</td>
                                        <td>{{ $row['user']->department->name ?? '—' }}</td>
                                        @foreach ($months as $key => $label)
                                            <td class="text-right">{{ $row['monthly'][$key] > 0 ? $row['monthly'][$key] : '—' }}</td>
                                        @endforeach
                                        <td class="text-right"><strong>{{ $row['total'] }}</strong></td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ count($months) + 3 }}" class="text-center text-muted">No approved leave requests in this period.</td>
                                    </tr>
                                @endforelse
                                </tbody>
                                <tfoot>
                                <tr>
                                    <td colspan="2"><strong>Total</strong></td>
                                    @foreach ($months as $key => $label)
                                        <td class="text-right"><strong>{{ $monthTotals[$key] }}</strong></td>
                                    @endforeach
                                    <td class="text-right"><strong>{{ array_sum($monthTotals) }}</strong></td>
                                </tr>
                                </tfoot>
                            </table>
                        </div>

                        <p class="text-muted" style="font-size:12px">
                            Showing "approved" leave requests only, from {{ $startDate->format('d M Y') }} to {{ $endDate->format('d M Y') }} (6 months). Leave spanning more than one month is split across the actual calendar days falling in each month.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

@endsection
