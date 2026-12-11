{{-- Artisan quotes: shown once the request itself is approved --}}
@php
    $quotes = $request->quotes;
    $canPrepare = $request->isCollectingQuotes() && auth()->user()->can('Prepare Artisan Quotes');
    $canDecide = $request->selection_status === 'pending' && auth()->user()->can('Approve Artisan Selection');
    $minQuotes = \App\Models\LaborRequest::MIN_QUOTES;
@endphp
<div class="block" id="artisan-quotes">
    <div class="block-header block-header-default">
        <h3 class="block-title"><i class="fa fa-users"></i> Artisan Quotes ({{ $quotes->count() }})</h3>
        <div class="block-options">
            @if($request->quotation_status)
                <span class="badge badge-{{ $request->quotation_status[1] }}">{{ $request->quotation_status[0] }}</span>
            @endif
            @if($request->selection_status === 'pending' && $request->selection_sent_at)
                <small class="text-muted ml-1">sent {{ $request->selection_sent_at->format('Y-m-d H:i') }}</small>
            @elseif(in_array($request->selection_status, ['approved', 'returned'], true) && $request->selection_decided_at)
                <small class="text-muted ml-1">{{ $request->selectionDecider?->name }} &middot; {{ $request->selection_decided_at->format('Y-m-d H:i') }}</small>
            @endif
        </div>
    </div>
    <div class="block-content">
        @php $lastMdComment = $request->selection_status === 'returned' ? $request->comments->where('stage', 'Returned to Procurement')->last() : null; @endphp
        @if($lastMdComment)
            <div class="alert alert-warning">
                <strong><i class="fa fa-undo"></i> Returned by {{ $lastMdComment->user?->name ?? 'MD' }}</strong>
                <small class="text-muted">&middot; {{ $lastMdComment->created_at?->format('Y-m-d H:i') }}</small>
                <div>{{ $lastMdComment->comment }}</div>
            </div>
        @endif
        @if($canPrepare)
            <form method="post" action="{{ route('labor.requests.quotes.store', $request->id) }}" enctype="multipart/form-data" class="row mb-3">
                @csrf
                <div class="col-md-3 mb-2">
                    <select name="artisan_id" class="form-control" required>
                        <option value="">Select Artisan</option>
                        @foreach(\App\Models\Supplier::artisans()->whereNotIn('id', $quotes->pluck('artisan_id'))->orderBy('name')->get() as $artisan)
                            <option value="{{ $artisan->id }}">{{ $artisan->name }}{{ $artisan->trade_skill ? ' (' . $artisan->trade_skill . ')' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 mb-2">
                    <input type="text" name="amount" class="form-control" placeholder="Amount ({{ $request->currency }})" required>
                </div>
                <div class="col-md-3 mb-2">
                    <input type="file" name="attachment" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx" required>
                </div>
                <div class="col-md-3 mb-2">
                    <input type="text" name="notes" class="form-control" placeholder="Notes (optional)" maxlength="500">
                </div>
                <div class="col-md-1 mb-2">
                    <button type="submit" class="btn btn-primary" title="Add quote"><i class="fa fa-plus"></i></button>
                </div>
            </form>
        @endif

        <div class="table-responsive">
            <table class="table table-bordered table-sm">
                <thead>
                    <tr>
                        @if($canPrepare || $canDecide)<th class="text-center">{{ $canDecide ? 'Approve' : 'Recommend' }}</th>@endif
                        <th>Artisan</th>
                        <th>Phone</th>
                        <th class="text-right">Amount</th>
                        <th>Attachment</th>
                        <th>Notes</th>
                        @if($canPrepare)<th></th>@endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($quotes as $quote)
                        <tr>
                            @if($canPrepare || $canDecide)
                                <td class="text-center">
                                    <input type="radio" form="selection-form" name="{{ $canDecide ? 'quote_id' : 'recommended_quote' }}"
                                        value="{{ $quote->id }}" @checked($quote->is_recommended)>
                                </td>
                            @endif
                            <td>
                                {{ $quote->artisan?->name }}
                                @if($quote->is_recommended)<span class="badge badge-info">Recommended</span>@endif
                                @if($request->selection_status === 'approved' && $quote->artisan_id == $request->artisan_id)<span class="badge badge-success">Approved</span>@endif
                            </td>
                            <td>{{ $quote->artisan?->phone ?? '-' }}</td>
                            <td class="text-right">{{ number_format($quote->amount, 0) }} {{ $request->currency }}</td>
                            <td><a href="{{ asset($quote->attachment) }}" target="_blank"><i class="fa fa-paperclip"></i> View</a></td>
                            <td>{{ $quote->notes }}</td>
                            @if($canPrepare)
                                <td class="text-center">
                                    <form method="post" action="{{ route('labor.requests.quotes.delete', [$request->id, $quote->id]) }}" onsubmit="return confirm('Remove this quote?')">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-danger" title="Remove"><i class="fa fa-times"></i></button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted">No quotes yet. At least {{ $minQuotes }} are needed.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($canPrepare)
            <form method="post" action="{{ route('labor.requests.quotes.send', $request->id) }}" id="selection-form" class="text-right mb-3">
                @csrf
                <textarea name="comment" class="form-control mb-2" rows="2" maxlength="1000" required
                    placeholder="Why do you recommend this artisan? (required)">{{ old('comment') }}</textarea>
                <button type="submit" class="btn btn-success" @disabled($quotes->count() < $minQuotes)>
                    <i class="fa fa-paper-plane"></i> Send to MD
                </button>
                @if($quotes->count() < $minQuotes)
                    <div><small class="text-muted">Add {{ $minQuotes - $quotes->count() }} more to send</small></div>
                @endif
            </form>
        @elseif($canDecide)
            <form method="post" action="{{ route('labor.requests.quotes.decide', $request->id) }}" id="selection-form" class="mb-3">
                @csrf
                <textarea name="comment" class="form-control mb-2" rows="2" placeholder="Comment (required when returning)">{{ old('comment') }}</textarea>
                <div class="text-right">
                    <button type="submit" name="decision" value="return" class="btn btn-warning"><i class="fa fa-undo"></i> Return to Procurement</button>
                    <button type="submit" name="decision" value="approve" class="btn btn-success"><i class="fa fa-check"></i> Approve Artisan</button>
                </div>
            </form>
        @endif
    </div>
</div>
