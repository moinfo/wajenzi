{{-- Draw on screen (phone or mouse), or upload a photo of the signature. $name: artisan_signature | witness_signature --}}
<div class="signature-pad">
    <canvas width="500" height="160" style="width: 100%; border: 1px dashed #999; border-radius: 4px; background: #fff; touch-action: none; cursor: crosshair;"></canvas>
    <input type="hidden" name="{{ $name }}_data">
    <div class="d-flex justify-content-between align-items-center mb-2">
        <small class="text-muted">Sign inside the box, or upload a picture</small>
        <button type="button" class="btn btn-sm btn-outline-secondary signature-clear">Clear</button>
    </div>
    <input type="file" name="{{ $name }}_file" class="form-control-file mb-2" accept=".png,.jpg,.jpeg">
</div>
