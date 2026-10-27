<div class="block-content">
    <form method="post" action="{{route('bulk_sms')}}" enctype="multipart/form-data"  autocomplete="off">
        @csrf
        <div class="form-group">
            <label>Send to</label>
            <div>
                <label class="css-control css-control-primary css-radio mr-3">
                    <input type="radio" class="css-control-input" name="audience" value="staff" checked>
                    <span class="css-control-indicator"></span> Staff (by department)
                </label>
                <label class="css-control css-control-primary css-radio mr-3">
                    <input type="radio" class="css-control-input" name="audience" value="mosms">
                    <span class="css-control-indicator"></span> MoSMS contacts
                </label>
                <label class="css-control css-control-primary css-radio">
                    <input type="radio" class="css-control-input" name="audience" value="single">
                    <span class="css-control-indicator"></span> Single number
                </label>
            </div>
        </div>

        <div class="form-group" id="audience-staff">
            <label for="input-ifd-id">Department</label>
            <select name="department_id" id="input-ifd-id" class="form-control">
                <option value="0">All Departments</option>
                @foreach ($departments as $department)
                    <option value="{{ $department->id }}" {{ ( $department->id == $object->department_id) ? 'selected' : '' }}> {{ $department->name }} </option>
                @endforeach
            </select>
        </div>

        <div class="form-group" id="audience-mosms" style="display:none;">
            <label for="input-group-id">Contact group</label>
            <select name="group_id" id="input-group-id" class="form-control">
                <option value="0">All contacts</option>
            </select>
        </div>

        <div class="form-group" id="audience-single" style="display:none;">
            <label for="input-single-phone">Phone number</label>
            <input type="text" name="single_phone" id="input-single-phone" class="form-control"
                   placeholder="e.g. 0712 345 678 or 255712345678" inputmode="tel" autocomplete="off">
            <small id="single-phone-hint" class="text-muted">Tanzanian mobile numbers only.</small>
        </div>

        <div class="form-group">
            <label for="input-message">Message</label>
            <textarea type="text" class="form-control" id="input-message" name="message"
                     placeholder="Your Text Here" rows="8" required>{{ $object->message ?? '' }}</textarea>
        </div>

        <div id="sms-cost-box" class="alert alert-info" style="font-size:0.9rem;">
            <table class="table table-sm mb-0" style="background:transparent;">
                <tr><td>Recipients <small class="text-muted">(Tanzanian numbers only)</small></td><td class="text-right font-w600" id="cost-recipients">--</td></tr>
                <tr><td>SMS per recipient</td><td class="text-right font-w600" id="cost-segments">1</td></tr>
                <tr><td>Total SMS to be used</td><td class="text-right font-w600" id="cost-total">--</td></tr>
                <tr><td>Estimated cost (<span id="cost-price">20</span> TZS / SMS)</td><td class="text-right font-w600" id="cost-amount">--</td></tr>
                <tr><td>Your SMS balance</td><td class="text-right font-w600" id="cost-balance">--</td></tr>
            </table>
            <div id="cost-warning" class="text-danger font-w600 mt-2" style="display:none;"></div>
        </div>

        <div class="form-group">
            @if($object->id ?? null)
                <input type="hidden" name="id" value="{{$object->id }}">
                <button type="submit" class="btn btn-alt-primary" name="updateItem"><i class="si si-check"></i> Update
                </button>
            @else
                <button type="submit" id="bulk-submit" class="btn btn-alt-primary col" name="addItem" value="Message">Submit</button>
            @endif
        </div>
    </form>
</div>
<script>
    (function() {
        var textarea = document.getElementById('input-message');
        if (!textarea) return;

        var GSM = "@£$¥èéùìòÇ\nØøÅåΔ_ΦΓΛΩΠΨΣΘΞ ÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZ" +
                  "ÄÖÑܧ¿abcdefghijklmnopqrstuvwxyzäöñüà\r^{}\\[~]|€";
        var data = {staff: {}, groups: [], total_contacts: null, balance: null, price: 20};

        // Same rules as the MoSMS gateway: GSM-7 160/153, Unicode 70/67.
        function segments(text) {
            var chars = Array.from(text), len = chars.length;
            if (len === 0) return 1;
            var unicode = chars.some(function (c) { return GSM.indexOf(c) === -1; });
            if (unicode) return len <= 70 ? 1 : Math.ceil(len / 67);
            return len <= 160 ? 1 : Math.ceil(len / 153);
        }
        function fmt(n) { return Number(n).toLocaleString('en-US'); }
        function el(id) { return document.getElementById(id); }
        function audience() { return document.querySelector('input[name="audience"]:checked').value; }

        var counter = document.createElement('div');
        counter.style.cssText = 'margin-top:4px;font-size:0.85rem;font-weight:600;';
        textarea.parentNode.appendChild(counter);

        // Mirrors MoSmsService::normalizePhone for Tanzanian mobiles (returns null when invalid).
        function tzPhone(raw) {
            var d = String(raw || '').replace(/\D/g, '');
            if (!d) return null;
            if (d.indexOf('255') === 0) { /* international form */ }
            else if (d.charAt(0) === '0') d = '255' + d.slice(1);
            else d = '255' + d;
            return /^255[67]\d{8}$/.test(d) ? d : null;
        }

        function recipients() {
            if (audience() === 'single') {
                return tzPhone(el('input-single-phone').value) ? 1 : 0;
            }
            if (audience() === 'mosms') {
                var gid = parseInt(el('input-group-id').value, 10);
                if (!gid) return data.total_contacts;
                var g = data.groups.filter(function (x) { return x.id === gid; })[0];
                return g ? g.contacts_count : null;
            }
            var v = data.staff[String(el('input-ifd-id').value)];
            return v === undefined ? 0 : v;
        }

        function update() {
            var text = textarea.value, seg = segments(text);
            counter.textContent = Array.from(text).length + ' characters (' + seg + ' SMS per recipient)';
            counter.style.color = seg <= 1 ? '#16A34A' : seg <= 3 ? '#EA580C' : '#DC2626';

            var r = recipients();
            el('cost-segments').textContent = seg;
            el('cost-price').textContent = fmt(data.price);
            el('cost-recipients').textContent = r === null ? '--' : fmt(r);
            var total = r === null ? null : r * seg;
            el('cost-total').textContent = total === null ? '--' : fmt(total);
            el('cost-amount').textContent = total === null ? '--' : fmt(total * data.price) + ' TZS';
            el('cost-balance').textContent = data.balance === null ? '--' : fmt(data.balance);

            var warn = el('cost-warning'), btn = el('bulk-submit');
            var short = total !== null && data.balance !== null && total > data.balance;
            warn.style.display = short ? 'block' : 'none';
            if (short) warn.textContent = 'Insufficient balance: you need ' + fmt(total - data.balance) + ' more SMS credit(s).';
            if (btn) btn.disabled = short || r === 0;
            var hint = el('single-phone-hint');
            if (audience() === 'single' && el('input-single-phone').value.trim() !== '') {
                hint.textContent = r === 1 ? 'Will be sent to +' + tzPhone(el('input-single-phone').value) : 'Not a valid Tanzanian mobile number.';
                hint.className = r === 1 ? 'text-success' : 'text-danger';
            } else {
                hint.textContent = 'Tanzanian mobile numbers only.';
                hint.className = 'text-muted';
            }
        }

        function toggle() {
            var a = audience();
            el('audience-staff').style.display = a === 'staff' ? '' : 'none';
            el('audience-mosms').style.display = a === 'mosms' ? '' : 'none';
            el('audience-single').style.display = a === 'single' ? '' : 'none';
            update();
        }

        Array.prototype.forEach.call(document.querySelectorAll('input[name="audience"]'), function (r) { r.addEventListener('change', toggle); });
        textarea.addEventListener('input', update);
        el('input-ifd-id').addEventListener('change', update);
        el('input-group-id').addEventListener('change', update);
        el('input-single-phone').addEventListener('input', update);
        update();

        fetch(@json(route('eSMS.audience')), {headers: {'Accept': 'application/json'}, credentials: 'same-origin'})
            .then(function (r) { return r.json(); })
            .then(function (d) {
                data = d;
                var sel = el('input-group-id');
                d.groups.forEach(function (g) {
                    var o = document.createElement('option');
                    o.value = g.id;
                    o.textContent = g.name + ' (' + fmt(g.contacts_count) + ')';
                    sel.appendChild(o);
                });
                sel.options[0].textContent = 'All contacts (' + (d.total_contacts === null ? '--' : fmt(d.total_contacts)) + ')';
                update();
            })
            .catch(function () { /* estimate stays at "--"; sending still works */ });
    })();
</script>
