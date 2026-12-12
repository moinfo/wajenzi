{{-- Payments move only after the company (with stamp), the artisan and the witness have signed --}}
@php
    $missing = $contract->missingSignatures();
    $canCollect = $missing && !$contract->isTerminated()
        && (auth()->user()->can('Sign Labor Contract') || auth()->user()->can('Prepare Artisan Quotes') || auth()->id() === $contract->company_signatory_id);
    $parties = [
        ['title' => 'Company', 'name' => $contract->companySignatory?->name, 'signature' => $contract->company_signature, 'at' => $contract->company_signed_at],
        ['title' => 'Office Stamp', 'name' => null, 'signature' => $contract->company_signature ? '/images/invoice-stamp.png' : null, 'at' => $contract->company_signed_at],
        ['title' => 'Artisan (Fundi)', 'name' => $contract->artisan?->name, 'signature' => $contract->artisan_signature, 'at' => $contract->artisan_signed_at],
        ['title' => 'Witness (Shahidi)', 'name' => $contract->witness_name, 'signature' => $contract->witness_signature, 'at' => $contract->witness_signed_at],
    ];
@endphp
<div class="block" id="signatures">
    <div class="block-header block-header-default">
        <h3 class="block-title"><i class="fa fa-signature"></i> Signatures & Stamp</h3>
        <div class="block-options">
            <span class="badge badge-{{ $missing ? 'warning' : 'success' }}">{{ $missing ? 'Incomplete' : 'All received' }}</span>
        </div>
    </div>
    <div class="block-content">
        @if($missing)
            <div class="alert alert-warning py-2">
                Payment phases will not move until these are received: <strong>{{ implode(', ', $missing) }}</strong>.
            </div>
        @endif

        <div class="row text-center">
            @foreach($parties as $party)
                <div class="col-6 col-md-3 mb-3">
                    <strong>{{ $party['title'] }}</strong>
                    <div class="border rounded d-flex align-items-center justify-content-center my-1" style="height: 90px;">
                        @if($party['signature'])
                            <img src="{{ asset($party['signature']) }}" alt="{{ $party['title'] }}" style="max-width: 100%; max-height: 86px;">
                        @else
                            <span class="text-muted"><i class="fa fa-times-circle"></i> Not received</span>
                        @endif
                    </div>
                    <small class="text-muted">
                        {{ $party['name'] }}
                        @if($party['signature'] && $party['at'])<br>{{ $party['at']->format('Y-m-d H:i') }}@endif
                    </small>
                </div>
            @endforeach
        </div>

        @if($canCollect)
            @if(blank($contract->company_signature))
                @include('components.signature_required')
            @endif
            <form method="post" action="{{ route('labor.contracts.sign', $contract->id) }}" enctype="multipart/form-data" class="mb-3">
                @csrf
                @if(blank($contract->company_signature) && filled(auth()->user()->file))
                    <div class="custom-control custom-checkbox mb-3">
                        <input type="checkbox" class="custom-control-input" id="sign_company" name="sign_company" value="1">
                        <label class="custom-control-label" for="sign_company">Sign for the company as {{ auth()->user()->name }} and put the office stamp</label>
                    </div>
                @endif
                <div class="row">
                    @if(blank($contract->artisan_signature))
                        <div class="col-md-6">
                            <label>Artisan signature &middot; {{ $contract->artisan?->name }}</label>
                            @include('labor.contracts._signature_pad', ['name' => 'artisan_signature'])
                        </div>
                    @endif
                    @if(blank($contract->witness_signature))
                        <div class="col-md-6">
                            <label>Witness signature</label>
                            <input type="text" name="witness_name" class="form-control mb-2" maxlength="255" value="{{ old('witness_name') }}" placeholder="Witness full name">
                            @include('labor.contracts._signature_pad', ['name' => 'witness_signature'])
                        </div>
                    @endif
                </div>
                <div class="text-right">
                    <button type="submit" class="btn btn-success"><i class="fa fa-check"></i> Save Signatures</button>
                </div>
            </form>
        @endif
    </div>
</div>
