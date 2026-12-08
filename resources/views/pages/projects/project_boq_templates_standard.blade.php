{{-- project_boq_templates_standard.blade.php - Standard BOQ Templates: live fill-in calculator.
     Separate page from the generic/ad-hoc "Save as Template" BOQ Templates page — never touches it. --}}
@extends('layouts.backend')

@section('content')

<div class="container-fluid">
    <div class="content">
        <div class="content-heading">Standard BOQ Templates
            @if($editingBoq)
                <small class="text-muted">Editing BOQ v{{ $editingBoq->version }} for {{ $editingBoq->project->project_name ?? 'this project' }} — saved quantities &amp; rates are pre-filled below</small>
            @else
                <small class="text-muted">Fill in Qty &amp; Rate, totals calculate automatically</small>
            @endif
            <div class="float-right">
                @can('Standard BOQ Templates')
                    <a href="{{ route('project_boq_templates_standard.prices') }}" class="btn btn-rounded min-width-125 mb-10 btn-alt-warning">
                        <i class="si si-settings">&nbsp;</i>Set Standard Prices
                    </a>
                @endcan
                <a href="{{ route('project_boqs') }}" class="btn btn-rounded min-width-125 mb-10 btn-alt-secondary">
                    <i class="si si-arrow-left">&nbsp;</i>Back to BOQs
                </a>
            </div>
        </div>
    </div>
</div>

@if(session('success'))
    <div class="container-fluid"><div class="alert alert-success">{{ session('success') }}</div></div>
@endif
@if(session('error'))
    <div class="container-fluid"><div class="alert alert-danger">{{ session('error') }}</div></div>
@endif

<style>
.boq{--ink:#1d2b2a;--mut:#667775;--line:#d5dddb;--acc:#1f5c55;--bg:#f5f8f7;--in:#fffbe6;font:14px/1.4 Arial,Helvetica,sans-serif;color:var(--ink);max-width:1200px;margin:0 auto;padding:0 16px 40px}
.boq *{box-sizing:border-box}
.boq .meta{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin-bottom:14px}
.boq label{display:flex;flex-direction:column;font-size:12px;color:var(--mut);gap:3px}
.boq input{font:inherit;color:var(--ink);padding:6px 8px;border:1px solid var(--line);border-radius:4px;background:#fff;min-width:0}
.boq .tabs{display:flex;flex-wrap:wrap;gap:4px;border-bottom:2px solid var(--acc);margin-bottom:10px}
.boq .tabs button{font:inherit;padding:8px 14px;border:1px solid var(--line);border-bottom:0;background:var(--bg);cursor:pointer;border-radius:4px 4px 0 0}
.boq .tabs button.on{background:var(--acc);color:#fff;border-color:var(--acc)}
.boq .bar{display:flex;justify-content:space-between;align-items:center;margin:10px 0;gap:10px;flex-wrap:wrap}
.boq .btn{font:inherit;padding:8px 16px;background:var(--acc);color:#fff;border:0;border-radius:4px;cursor:pointer}
.boq .btn.alt{background:#fff;color:var(--acc);border:1px solid var(--acc)}
.boq .wrap{overflow-x:auto}
.boq table{border-collapse:collapse;width:100%;min-width:720px}
.boq th{background:var(--acc);color:#fff;text-align:left;padding:7px 8px;font-size:12px;position:sticky;top:0;z-index:1}
.boq td{padding:3px 8px;border-bottom:1px solid var(--line);vertical-align:middle}
.boq .n{text-align:right;white-space:nowrap}
.boq td input{width:100%;text-align:right}
.boq td input.u{text-align:left}
.boq td input.q,.boq td input.r{background:var(--in)}
.boq td input.r.auto{background:#e8f8f0;border-color:#8fd6b4}
.boq td input.q.linked{background:#eaf1fb;border-color:#9db8e8;color:#1f3f6e}
.boq td input.r.mirror{background:#fdf2fa;border-color:#e3a6d8}
.boq td input.d{text-align:left}
.boq .act{text-align:center;white-space:nowrap}
.boq .del-btn{font:inherit;width:22px;height:22px;line-height:1;border:1px solid #e3b4ae;background:#fdecea;color:#b3261e;border-radius:4px;cursor:pointer}
.boq .del-btn:hover{background:#f8c9c3}
.boq .add-btn{font:12px/1 inherit;padding:3px 8px;border:1px solid rgba(255,255,255,.6);background:transparent;color:#fff;border-radius:4px;cursor:pointer}
.boq .sec1 .add-btn,.boq .sec2 .add-btn{border-color:var(--acc);color:var(--acc)}
.boq .add-btn:hover{background:rgba(255,255,255,.15)}
.boq .sec1 .add-btn:hover,.boq .sec2 .add-btn:hover{background:rgba(31,92,85,.1)}
.boq .sec0 td{background:var(--acc);color:#fff;font-weight:700;padding:8px;font-size:14px}
.boq .sec1 td{background:#dcebe8;font-weight:700;font-size:14px}
.boq .sec2 td{background:var(--bg);font-weight:700;font-size:14px}
.boq .lb td{font-weight:700;color:var(--mut)}
.boq .st td{font-weight:700;background:var(--bg);border-top:1px solid var(--acc)}
.boq .sum td{padding:9px 8px;font-size:15px}
.boq .gt td{background:var(--acc);color:#fff;font-weight:700;font-size:16px}
.boq .hint{font-size:12px;color:var(--mut)}
.boq select{font:inherit;color:var(--ink);padding:6px 8px;border:1px solid var(--line);border-radius:4px;background:#fff;min-width:0;width:100%}
.boq .search-row{margin-bottom:8px}
.boq .search-row input{width:100%;max-width:360px;padding:8px 10px}
.boq .no-match{text-align:center;color:var(--mut);padding:18px!important}
</style>

<div class="boq" id="boq">
<div class="meta" id="meta"></div>
<div class="tabs" id="tabs"></div>
<div class="search-row" id="searchRow"><input type="text" id="itemSearch" placeholder="Search items in this bill..."></div>
<div class="bar"><span class="hint" id="hint">Fill the yellow cells (Qty and Rate). Amounts and totals calculate automatically. Your work is auto-saved in this browser as a draft — use "Save to Project BOQ" or "Download PDF" to keep it permanently.</span>
<span><button class="btn alt" id="delSel" style="display:none;background:#fdecea;color:#b3261e;border-color:#e3b4ae">Delete Selected</button> <button class="btn alt" id="clr">Clear all</button> <button class="btn alt" id="save">Save to Project BOQ</button> <button class="btn" id="pdf">Download PDF</button></span></div>
<div class="hint" id="autosaveNote" style="margin-top:-6px;margin-bottom:8px"></div>
<div class="wrap" id="view"></div>
</div>

<form id="saveForm" method="POST" action="{{ route('project_boq_templates_standard.save') }}" style="display:none;">
    @csrf
    <input type="hidden" name="project_id" id="saveProjectId">
    <input type="hidden" name="bills" id="saveBillsPayload">
</form>

<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.2/jspdf.plugin.autotable.min.js"></script>
<script>
(function(){
let DATA = @json($bills);
const PRICES = @json($priceMap);
const PROJECTS = @json($projects->map(fn($p) => ['id' => $p->id, 'name' => $p->project_name])->values());
const META=[['project','Project (choose from the system)'],['client','Client'],['location','Location'],['preparedBy','Prepared by (QS)'],['date','Date'],['currency','Currency']];
const EDITING_PROJECT_ID = @json($editingBoq->project_id ?? null);
const meta={currency:'TZS',date:new Date().toISOString().slice(0,10),project_id:EDITING_PROJECT_ID?String(EDITING_PROJECT_ID):''};
const $=id=>document.getElementById(id);
const fmt=v=>v?v.toLocaleString('en-US',{maximumFractionDigits:2,minimumFractionDigits:0}):'-';
const parse=v=>{const x=parseFloat(String(v).replace(/,/g,''));return isNaN(x)?null:x};
const E=s=>String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/"/g,'&quot;');
const MIRROR_PAIRS=[['SKIMMING','PAINTING'],['BRANDERING','CEILING WORK']];
// ---- Auto-save to this browser (localStorage) so a refresh/accidental close doesn't lose work ----
// Skipped when opened to edit a specific existing BOQ — its real saved data (loaded
// server-side) always takes priority over any unrelated leftover browser draft.
const STORAGE_KEY='boq_std_calc_draft_v1';
let restoredDraft=false;
try{
  const saved=!EDITING_PROJECT_ID?localStorage.getItem(STORAGE_KEY):null;
  if(saved){
    const parsed=JSON.parse(saved);
    if(parsed&&Array.isArray(parsed.data)&&parsed.data.length===DATA.length){
      const when=parsed.savedAt?new Date(parsed.savedAt).toLocaleString():'earlier';
      if(confirm('A saved draft from '+when+' was found for this calculator. Restore it?\n\n(Cancel discards it and starts fresh.)')){
        DATA=parsed.data;
        Object.assign(meta,parsed.meta||{});
        restoredDraft=true;
      }else{
        localStorage.removeItem(STORAGE_KEY);
      }
    }
  }
}catch(e){}
let autoSaveTimer=null;
function scheduleAutoSave(){
  clearTimeout(autoSaveTimer);
  autoSaveTimer=setTimeout(()=>{
    try{
      localStorage.setItem(STORAGE_KEY,JSON.stringify({data:DATA,meta,savedAt:new Date().toISOString()}));
      const el=document.getElementById('autosaveNote');
      if(el)el.textContent='Draft auto-saved in this browser at '+new Date().toLocaleTimeString();
    }catch(e){}
  },600);
}
// ---- numbering + totals ----
function number(list,prefix){list.forEach((n,i)=>{if(n.t==='n'){n.no=prefix?prefix+'.'+(i+1):String(i+1);}});
  let c=0;list.forEach(n=>{if(n.t==='n'){number(n.c,n.no)}else{c++;n.no=(prefix?prefix+'.':'')+c}});}
DATA.forEach(b=>number(b.c,''));
// Auto-fill Rate from the standard price catalog (Settings > BOQ Items) where available.
// Skipped when restoring a draft — the saved rates (including any manual edits) already hold.
function applyPrices(list){list.forEach(n=>{if(n.t==='n')applyPrices(n.c);else if(n.t==='i'){if(n.r!=null)return;const key=n.d.toLowerCase().trim().replace(/\s+/g,' ');if(PRICES[key]!=null){n.r=PRICES[key];n._auto=true}}})}
DATA.forEach(b=>applyPrices(b.c));
const pricedCount=(()=>{let c=0;const w=n=>n.t==='n'?n.c.forEach(w):n.t==='i'&&n.r!=null&&c++;DATA.forEach(b=>b.c.forEach(w));return c})();
if(pricedCount>0){$('hint').innerHTML=`<span style="color:#1f5c55;font-weight:600">${pricedCount} item(s)</span> auto-filled with standard prices (green cells) — edit any of them if the price has changed. Fill the yellow cells (Qty and remaining Rates). Your work auto-saves in this browser as you type.`}
DATA.forEach(b=>{linkLabour(b.c);linkMirrors(b.c)});
// Business rule: within a section, "LABOUR CHARGE" for a block-laying cluster = qty of
// the blocks item; "LABOUR CHARGE FOR STEEL FIXING" (or a plain "LABOUR CHARGE" right
// after a steel/rebar cluster) = total qty of the steel bar / rebar items just before it.
// Other "LABOUR CHARGE FOR ..." lines (backfilling, formwork, etc.) are untouched.
function linkLabour(list){
  list.forEach(n=>{if(n.t==='n')linkLabour(n.c)});
  const norm=s=>s.toLowerCase().trim().replace(/\s+/g,' ');
  let blocksQty=null,steelSum=0,hasSteel=false;
  list.forEach(n=>{
    if(n.t==='n'){blocksQty=null;steelSum=0;hasSteel=false;return}
    if(n.t!=='i')return;
    if(/blocks/i.test(n.d))blocksQty=n.q;
    if(/steel bar/i.test(n.d)||/\brebars?\b/i.test(n.d)){hasSteel=true;steelSum+=(n.q||0)}
    const key=norm(n.d);
    if(key==='labour charge for steel fixing'){
      if(hasSteel){n.q=steelSum>0?steelSum:null;n._linked='steel'}else{n._linked=null}
      blocksQty=null;steelSum=0;hasSteel=false;
    }else if(key==='labour charge'){
      if(blocksQty!=null){n.q=blocksQty>0?blocksQty:null;n._linked='blocks'}
      else if(hasSteel){n.q=steelSum>0?steelSum:null;n._linked='steel'}
      else{n._linked=null}
      blocksQty=null;steelSum=0;hasSteel=false;
    }
  });
}
// Business rule: these labour charges are done by the same crew at the same lump-sum
// rate, so their Rate always mirrors each other — editing either one updates both.
function findLabourChargeIn(list,sectionName){
  for(const n of list){
    if(n.t!=='n')continue;
    if(n.d.toUpperCase().trim()===sectionName){
      return n.c.find(c=>c.t==='i'&&c.d.toLowerCase().trim()==='labour charge')||null;
    }
    const found=findLabourChargeIn(n.c,sectionName);
    if(found)return found;
  }
  return null;
}
function linkMirrors(list){
  MIRROR_PAIRS.forEach(([a,b])=>{
    const na=findLabourChargeIn(list,a),nb=findLabourChargeIn(list,b);
    if(na&&nb){na._mirror=nb;na._mirrorLabel=b;nb._mirror=na;nb._mirrorLabel=a}
  });
}
const amt=n=>(n.q!=null&&n.r!=null)?n.q*n.r:0;
const sum=n=>n.t==='i'?amt(n):n.t==='l'?0:n.c.reduce((a,x)=>a+sum(x),0);
const billTotal=b=>b.c.reduce((a,x)=>a+sum(x),0);
let cur='sum';
// ---- UI ----
$('meta').innerHTML=META.map(([k,l])=>{
  if(k==='project'){
    const opts=['<option value="">-- select a project --</option>'].concat(PROJECTS.map(p=>`<option value="${p.id}">${E(p.name)}</option>`)).join('');
    return `<label>${l}<select data-m="project_id" id="projectSelect">${opts}</select></label>`;
  }
  return `<label>${l}<input data-m="${k}" value="${meta[k]||''}"></label>`;
}).join('');
$('meta').oninput=e=>{
  meta[e.target.dataset.m]=e.target.value;
  if(cur==='sum')draw();
  scheduleAutoSave();
};
$('meta').onchange=$('meta').oninput;
function tabs(){$('tabs').innerHTML=[['sum','Summary'],...DATA.map(b=>[b.id,b.name])].map(([id,t])=>`<button class="${id===cur?'on':''}" data-t="${id}">${t}</button>`).join('');$('searchRow').style.display=cur==='sum'?'none':''}
$('tabs').onclick=e=>{if(e.target.dataset.t){cur=e.target.dataset.t;tabs();draw()}};
let tot=[],parentOf=[];
function nodeMatches(n,q){if(n.t==='i')return n.d.toLowerCase().includes(q);if(n.t==='n')return n.c.some(c=>nodeMatches(c,q));return false}
function rows(list,d,out,q){list.forEach(n=>{
  if(n.t==='n'){
    if(q&&!nodeMatches(n,q))return;
    const i=tot.push(n)-1;parentOf[i]=list;
    out.push(`<tr class="sec${Math.min(d,2)}"><td>${n.no}</td><td colspan="5">${E(n.d)}</td><td class="act"><button type="button" class="add-btn" data-sec="${i}" title="Add an item here">+ Item</button></td><td></td></tr>`);
    rows(n.c,d+1,out,q);
    out.push(`<tr class="st"><td></td><td colspan="4">TOTAL COST FOR ${E(n.d)}</td><td class="n" data-s="${i}">${fmt(sum(n))}</td><td></td><td></td></tr>`)}
  else if(n.t==='l'){if(!q)out.push(`<tr class="lb"><td>${n.no}</td><td colspan="7">${E(n.d)}</td></tr>`)}
  else{
    if(q&&!n.d.toLowerCase().includes(q))return;
    const i=tot.push(n)-1;parentOf[i]=list;
    const linkedTitle=n._linked==='blocks'?'Auto = quantity of blocks in this section':n._linked==='steel'?'Auto = total steel bar / rebar quantity in this section':'';
    const rTitle=n._mirror?'Same lump-sum rate as '+n._mirrorLabel+' — editing either one updates both':(n._auto?'Auto-filled from the standard price list':'');
    out.push(`<tr><td>${n.no}</td><td><input class="d" data-i="${i}" data-f="d" value="${E(n.d)}"></td><td style="width:70px"><input class="u" data-i="${i}" data-f="u" value="${E(n.u||'')}"></td><td style="width:100px"><input class="q${n._linked?' linked':''}" inputmode="decimal" data-i="${i}" data-f="q" value="${n.q==null?'':n.q}" ${n._linked?'readonly title="'+linkedTitle+'"':''}></td><td style="width:120px"><input class="r${n._auto?' auto':''}${n._mirror?' mirror':''}" inputmode="decimal" data-i="${i}" data-f="r" value="${n.r==null?'':n.r}" title="${rTitle}"></td><td class="n" style="width:130px" data-a="${i}">${fmt(amt(n))}</td><td class="act"><button type="button" class="del-btn" data-i="${i}" title="Remove this item">&times;</button></td><td class="act"><input type="checkbox" class="sel" data-i="${i}" ${n._selected?'checked':''}></td></tr>`)}
})}
function draw(){const v=$('view');
  if(cur==='sum'){let g=0;const r=DATA.map((b,i)=>{const t=billTotal(b);g+=t;return `<tr class="sum"><td>${i+1}</td><td colspan="4">TOTAL BUDGET FOR ${E(b.name.toUpperCase())}</td><td class="n" data-b="${b.id}">${fmt(t)}</td><td class="act"><input type="checkbox" class="bill-sel" data-bid="${b.id}" ${b._selected?'checked':''} title="Include in PDF download"></td></tr>`}).join('');
    v.innerHTML=`<table><thead><tr><th>S/N</th><th colspan="4">SUMMARY</th><th class="n">TOTAL (${E(meta.currency||'')})</th><th style="width:70px">Download</th></tr></thead><tbody>${r}<tr class="gt"><td></td><td colspan="4">TOTAL CONSTRUCTION BUDGET FOR THE PROJECT</td><td class="n" id="gt">${fmt(g)}</td><td></td></tr></tbody></table><p class="hint" style="margin-top:8px">Tick one or more bills above, then Download PDF — only the ticked bills will be included. Leave none ticked to download everything.</p>`;$('delSel').style.display='none';return}
  const b=DATA.find(x=>x.id===cur);linkLabour(b.c);linkMirrors(b.c);tot=[];parentOf=[];const out=[];
  const q=($('itemSearch')&&$('itemSearch').value||'').trim().toLowerCase();
  rows(b.c,0,out,q);
  const noMatch=(q&&out.length===0)?`<tr><td colspan="8" class="no-match">No items match "${E(q)}".</td></tr>`:'';
  v.innerHTML=`<table><thead><tr><th>S/N</th><th>DESCRIPTION</th><th>UNIT</th><th class="n">QUANTITY</th><th class="n">PRICE</th><th class="n">TOTAL</th><th></th><th style="width:34px"><input type="checkbox" id="selectAll" title="Select all visible items"></th></tr></thead><tbody>${out.join('')}${noMatch}<tr class="gt"><td></td><td colspan="4">TOTAL BUDGET FOR ${E(b.name.toUpperCase())}</td><td class="n" id="bt">${fmt(billTotal(b))}</td><td></td><td></td></tr></tbody></table>`;updateDelSelBtn()}
$('itemSearch').addEventListener('input',()=>{if(cur!=='sum')draw()});
function rerender(){const b=DATA.find(x=>x.id===cur);if(b)number(b.c,'');draw()}
$('view').oninput=e=>{const t=e.target,i=t.dataset.i;if(i==null)return;const n=tot[i];
  n[t.dataset.f]=(t.dataset.f==='u'||t.dataset.f==='d')?t.value:parse(t.value);
  if(t.dataset.f==='r'){n._auto=false;t.classList.remove('auto');t.title=''}
  const b=DATA.find(x=>x.id===cur);
  if(t.dataset.f==='r'&&n._mirror){
    n._mirror.r=n.r;
    const mi=tot.indexOf(n._mirror);
    if(mi>-1){
      const ri=document.querySelector(`input.r[data-i="${mi}"]`);
      if(ri){ri.value=n.r==null?'':n.r}
      const ac2=document.querySelector(`[data-a="${mi}"]`);
      if(ac2)ac2.textContent=fmt(amt(n._mirror));
    }
  }
  if(t.dataset.f==='q'||t.dataset.f==='d'){
    linkLabour(b.c);
    tot.forEach((ln,li)=>{
      if(ln.t!=='i')return;
      const qi=document.querySelector(`input.q[data-i="${li}"]`);
      if(!qi||qi===t)return;
      if(ln._linked){qi.value=ln.q==null?'':ln.q;qi.readOnly=true;qi.classList.add('linked')}
      else{qi.readOnly=false;qi.classList.remove('linked')}
      const ac=document.querySelector(`[data-a="${li}"]`);
      if(ac)ac.textContent=fmt(amt(ln));
    });
  }
  document.querySelector(`[data-a="${i}"]`).textContent=fmt(amt(n));
  document.querySelectorAll('[data-s]').forEach(c=>c.textContent=fmt(sum(tot[c.dataset.s])));
  $('bt').textContent=fmt(billTotal(b));
  scheduleAutoSave();
};
function countSelected(list){let c=0;list.forEach(n=>{if(n.t==='n')c+=countSelected(n.c);else if(n.t==='i'&&n._selected)c++});return c}
function updateDelSelBtn(){
  const b=DATA.find(x=>x.id===cur);
  const count=b?countSelected(b.c):0;
  $('delSel').style.display=count?'':'none';
  $('delSel').textContent='Delete Selected ('+count+')';
}
$('view').onclick=e=>{
  const del=e.target.closest('.del-btn');
  if(del){const i=del.dataset.i,n=tot[i],arr=parentOf[i];const idx=arr.indexOf(n);if(idx>-1)arr.splice(idx,1);rerender();scheduleAutoSave();return}
  const add=e.target.closest('.add-btn');
  if(add){const sec=tot[add.dataset.sec];sec.c.push({t:'i',d:'New item',u:'',q:null,r:null});rerender();scheduleAutoSave();return}
  if(e.target.id==='selectAll'){
    const checked=e.target.checked;
    tot.forEach(n=>{if(n.t==='i')n._selected=checked});
    document.querySelectorAll('.sel').forEach(cb=>cb.checked=checked);
    updateDelSelBtn();
    return;
  }
  if(e.target.classList.contains('sel')){
    tot[e.target.dataset.i]._selected=e.target.checked;
    updateDelSelBtn();
    return;
  }
  if(e.target.classList.contains('bill-sel')){
    const bill=DATA.find(x=>x.id===e.target.dataset.bid);
    if(bill)bill._selected=e.target.checked;
  }
};
$('delSel').onclick=()=>{
  const b=DATA.find(x=>x.id===cur);if(!b)return;
  const count=countSelected(b.c);
  if(!count||!confirm(`Delete ${count} selected item(s)? This cannot be undone.`))return;
  (function removeSelected(list){
    for(let k=list.length-1;k>=0;k--){
      const n=list[k];
      if(n.t==='n')removeSelected(n.c);
      else if(n.t==='i'&&n._selected)list.splice(k,1);
    }
  })(b.c);
  rerender();
  scheduleAutoSave();
};
$('clr').onclick=()=>{if(!confirm('Clear all quantities and prices? (Auto-filled standard prices will be re-applied.)'))return;const w=n=>n.t==='n'?n.c.forEach(w):n.t==='i'&&(n.q=n.u==='LS'?1:null,n.r=null,n._auto=false,n._linked=null,n._selected=false);DATA.forEach(b=>b.c.forEach(w));DATA.forEach(b=>applyPrices(b.c));DATA.forEach(b=>{linkLabour(b.c);linkMirrors(b.c)});draw();scheduleAutoSave()};
// ---- Save to Project BOQ (only items with a quantity filled in; nothing else is persisted) ----
function filledNodes(list){
  const out=[];
  list.forEach(n=>{
    if(n.t==='n'){const kids=filledNodes(n.c);if(kids.length)out.push({t:'n',d:n.d,c:kids})}
    else if(n.t==='i'&&n.q!=null&&n.q>0)out.push({t:'i',d:n.d,u:n.u,q:n.q,r:n.r});
  });
  return out;
}
$('save').onclick=()=>{
  DATA.forEach(b=>{linkLabour(b.c);linkMirrors(b.c)});
  const pid=meta.project_id;
  if(!pid){alert('Please choose a project first.');$('projectSelect')?.focus();return}
  const payload=DATA.map(b=>({id:b.id,name:b.name,c:filledNodes(b.c)})).filter(b=>b.c.length);
  if(!payload.length){alert('No quantities were filled in yet — nothing to save.');return}
  const itemCount=(()=>{let c=0;const w=n=>n.t==='n'?n.c.forEach(w):c++;payload.forEach(b=>b.c.forEach(w));return c})();
  if(!confirm(`Save ${itemCount} item(s) as a new DRAFT BOQ for this project? You can continue editing it afterwards on the BOQ page.`))return;
  $('saveProjectId').value=pid;
  $('saveBillsPayload').value=JSON.stringify(payload);
  try{localStorage.removeItem(STORAGE_KEY)}catch(e){}
  $('saveForm').submit();
};
// ---- PDF ----
$('pdf').onclick=()=>{DATA.forEach(b=>{linkLabour(b.c);linkMirrors(b.c)});const {jsPDF}=window.jspdf;const doc=new jsPDF({unit:'mm',format:'a4'});const G=[31,92,85],cur_=meta.currency||'';
  doc.setFont('helvetica','bold');doc.setFontSize(20);doc.setTextColor(...G);doc.text('BILL OF QUANTITIES',14,24);
  doc.setFontSize(10);doc.setTextColor(40);let y=36;
  META.forEach(([k,l])=>{doc.setFont('helvetica','bold');doc.text(l+':',14,y);doc.setFont('helvetica','normal');doc.text(String(meta[k]||'-'),52,y);y+=7});
  const selectedBills=DATA.filter(b=>b._selected);
  const pdfBills=selectedBills.length?selectedBills:DATA;
  let g=0;const sb=pdfBills.map((b,i)=>{const t=billTotal(b);g+=t;return [i+1,b.name.toUpperCase(),fmt(t)]});
  sb.push(['','TOTAL CONSTRUCTION BUDGET FOR THE PROJECT',fmt(g)]);
  doc.autoTable({startY:y+6,head:[['S/N','SUMMARY','TOTAL ('+cur_+')']],body:sb,theme:'grid',headStyles:{fillColor:G},styles:{fontSize:10,cellPadding:3},columnStyles:{0:{cellWidth:14},2:{halign:'right',cellWidth:48}},
    didParseCell:d=>{if(d.section==='body'&&d.row.index===sb.length-1){d.cell.styles.fontStyle='bold';d.cell.styles.fillColor=[220,235,232]}}});
  pdfBills.forEach(b=>{const body=[];const walk=(l,d)=>l.forEach(n=>{
      if(n.t==='n'){body.push([{content:n.no,styles:{fontStyle:'bold'}},{content:n.d,colSpan:5,styles:{fontStyle:'bold',fillColor:d===0?G:d===1?[220,235,232]:[240,244,243],textColor:d===0?255:20}}]);walk(n.c,d+1);
        body.push(['',{content:'TOTAL COST FOR '+n.d,colSpan:4,styles:{fontStyle:'bold'}},{content:fmt(sum(n)),styles:{fontStyle:'bold',halign:'right'}}].map((c,i)=>i===0?{content:c,styles:{fillColor:[240,244,243]}}:(c.styles=Object.assign({fillColor:[240,244,243]},c.styles),c)))}
      else if(n.t==='l')body.push([n.no,{content:n.d,colSpan:5,styles:{fontStyle:'bold'}}]);
      else body.push([n.no,n.d,n.u||'',n.q==null?'':fmt(n.q),n.r==null?'':fmt(n.r),amt(n)?fmt(amt(n)):'-'])});
    walk(b.c,0);body.push([{content:'TOTAL BUDGET FOR '+b.name.toUpperCase(),colSpan:5,styles:{fontStyle:'bold',fillColor:G,textColor:255}},{content:fmt(billTotal(b)),styles:{fontStyle:'bold',halign:'right',fillColor:G,textColor:255}}]);
    doc.addPage();doc.setFontSize(14);doc.setFont('helvetica','bold');doc.setTextColor(...G);doc.text(b.name.toUpperCase(),14,16);
    doc.autoTable({startY:20,head:[['S/N','DESCRIPTION','UNIT','QTY','PRICE','TOTAL']],body,theme:'grid',margin:{left:10,right:10,bottom:14},showHead:'everyPage',
      headStyles:{fillColor:G,fontSize:8},styles:{fontSize:8,cellPadding:1.6,lineColor:[213,221,219]},
      columnStyles:{0:{cellWidth:16},2:{cellWidth:14},3:{halign:'right',cellWidth:20},4:{halign:'right',cellWidth:24},5:{halign:'right',cellWidth:28}}})});
  const n=doc.getNumberOfPages();for(let i=1;i<=n;i++){doc.setPage(i);doc.setFontSize(8);doc.setFont('helvetica','normal');doc.setTextColor(110);
    doc.text((meta.project||'Bill of Quantities')+' - '+(meta.date||''),10,290);doc.text('Page '+i+' of '+n,200,290,{align:'right'})}
  const fileTag=selectedBills.length===1?selectedBills[0].name:(meta.project||'Project');
  doc.save('BOQ_'+fileTag.replace(/[^\w]+/g,'_')+'.pdf')};
tabs();draw();
})();
</script>

@endsection
