@extends('layouts.backend')

@section('content')
    <div class="content">
        <div class="row">
            <div class="col-6">
                <a href="{{ route('eSMS.contacts', array_filter(['type' => $type === 'tanzanian' ? null : 'tanzanian', 'search' => $search])) }}"
                   class="d-block text-decoration-none" style="text-decoration:none;color:inherit;" title="Click to filter">
                <div class="block block-rounded {{ $type === 'tanzanian' ? 'border border-success' : '' }}" style="{{ $type === 'tanzanian' ? 'box-shadow:0 0 0 2px #46c37b;' : '' }}">
                    <div class="block-content block-content-full d-flex align-items-center justify-content-between">
                        <div>
                            <div class="font-size-h2 font-w700 text-success">{{ $stats ? number_format($stats['tanzanian']) : '--' }}</div>
                            <div class="font-w600">Tanzanian numbers</div>
                            <small class="text-muted">255&hellip; &middot; receive SMS</small>
                        </div>
                        <i class="fa fa-2x fa-phone text-success"></i>
                    </div>
                </div>
                </a>
            </div>
            <div class="col-6">
                <a href="{{ route('eSMS.contacts', array_filter(['type' => $type === 'international' ? null : 'international', 'search' => $search])) }}"
                   class="d-block text-decoration-none" style="text-decoration:none;color:inherit;" title="Click to filter">
                <div class="block block-rounded {{ $type === 'international' ? 'border border-warning' : '' }}" style="{{ $type === 'international' ? 'box-shadow:0 0 0 2px #ffb119;' : '' }}">
                    <div class="block-content block-content-full d-flex align-items-center justify-content-between">
                        <div>
                            <div class="font-size-h2 font-w700 text-warning">{{ $stats ? number_format($stats['international']) : '--' }}</div>
                            <div class="font-w600">International numbers</div>
                            <small class="text-muted">Not 255 &middot; excluded from bulk SMS</small>
                        </div>
                        <i class="fa fa-2x fa-globe text-warning"></i>
                    </div>
                </div>
                </a>
            </div>
        </div>

        <div class="block block-rounded">
            <div class="block-header block-header-default">
                <h3 class="block-title">
                    <i class="fa fa-address-book"></i> All Contacts
                    <small class="text-muted">
                        @if($type === 'tanzanian') &mdash; Tanzanian numbers
                        @elseif($type === 'international') &mdash; International numbers
                        @endif
                        ({{ number_format($total) }})
                    </small>
                </h3>
                <div class="block-options">
                    <a href="{{ route('eSMS') }}" class="btn btn-sm btn-secondary">
                        <i class="fa fa-arrow-left"></i> Back to Messages
                    </a>
                </div>
            </div>
            <div class="block-content">
                @if($error)
                    <div class="alert alert-danger">{{ $error }}</div>
                @endif

                <form method="GET" action="{{ route('eSMS.contacts') }}" class="mb-3">
                    @if($type)<input type="hidden" name="type" value="{{ $type }}">@endif
                    <div class="input-group">
                        <input type="text" name="search" class="form-control" value="{{ $search }}"
                               placeholder="Search by name or phone number">
                        <div class="input-group-append">
                            <button class="btn btn-primary" type="submit"><i class="fa fa-search"></i> Search</button>
                            @if($search !== '' || $type)
                                <a href="{{ route('eSMS.contacts') }}" class="btn btn-secondary">Clear / Show all</a>
                            @endif
                        </div>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-vcenter">
                        <thead>
                        <tr>
                            <th class="text-center" style="width: 60px;">#</th>
                            <th>Name</th>
                            <th>Phone</th>
                            <th>Email</th>
                            <th>Birthday</th>
                            <th>Groups</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($contacts as $contact)
                            <tr>
                                <td class="text-center">{{ ($contacts->currentPage() - 1) * $contacts->perPage() + $loop->iteration }}</td>
                                <td class="font-w600">{{ $contact['name'] ?? '-' }}</td>
                                <td><i class="fa fa-phone fa-xs text-muted"></i> {{ $contact['phone'] ?? '-' }}</td>
                                <td>{{ $contact['email'] ?? '-' }}</td>
                                <td>{{ !empty($contact['birth_date']) ? \Carbon\Carbon::parse($contact['birth_date'])->format('d M Y') : '-' }}</td>
                                <td>
                                    @forelse($contact['groups'] ?? [] as $group)
                                        <span class="badge badge-primary">{{ $group['name'] ?? $group }}</span>
                                    @empty
                                        <span class="text-muted">-</span>
                                    @endforelse
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">No contacts found.</td>
                            </tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-3">
                    <small class="text-muted">
                        Showing {{ $contacts->firstItem() ?? 0 }}&ndash;{{ $contacts->lastItem() ?? 0 }} of {{ number_format($total) }}
                    </small>
                    {{ $contacts->links() }}
                </div>
            </div>
        </div>
    </div>
@endsection
