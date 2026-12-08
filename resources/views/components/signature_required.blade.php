{{-- Shown only to a user with no signature on file; once saved, only the administrator can change it --}}
@if(blank(auth()->user()->file))
    <div class="alert alert-warning mb-4">
        <strong><i class="fa fa-pencil"></i> You have no signature on file.</strong>
        Inspections cannot be submitted or approved without one.
        <form method="post" action="{{ route('profile.signature') }}" enctype="multipart/form-data" class="form-inline mt-2">
            @csrf
            <input type="file" name="signature" class="form-control-file mr-2" style="width: auto;" accept=".png,.jpg,.jpeg" required>
            <button type="submit" class="btn btn-sm btn-primary">Upload My Signature</button>
        </form>
        @error('signature')<div class="text-danger mt-1">{{ $message }}</div>@enderror
    </div>
@endif
