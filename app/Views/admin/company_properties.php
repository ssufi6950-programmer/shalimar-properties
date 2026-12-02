<?= $this->extend('admin/layouts/main') ?>
<?= $this->section('content') ?>
<?php
$listed=0;foreach($rows as$row)if(array_filter($row['offers']??[],static fn($offer)=>(int)$offer['is_public']===1))$listed++;
$mayCreate=can('resale_listings.view')&&can('resale_listings.edit')&&can('resale_listings.approve');
?>
<style>
.company-inventory .company-header{display:flex;justify-content:space-between;gap:16px;align-items:center;margin-bottom:20px}.company-inventory h1{margin:0 0 5px}.company-inventory .company-subtitle{color:var(--bs-secondary-color,#64748b);margin:0}.company-inventory .company-stats{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:18px}.company-inventory .company-stat{flex:1;min-width:130px;padding:14px 18px;border:1px solid var(--bs-border-color,#e2e8f0);border-radius:12px;background:var(--bs-body-bg,#fff)}.company-inventory .company-stat strong{font-size:23px;display:block;color:#13654d}.company-inventory .company-stat span{font-size:12px;color:var(--bs-secondary-color,#64748b)}.company-inventory .company-toolbar{padding:16px;display:flex;gap:12px;flex-wrap:wrap;align-items:center;border-bottom:1px solid var(--bs-border-color,#e2e8f0)}.company-inventory .company-toolbar input{flex:1;min-width:190px}.company-inventory .company-toolbar select{width:auto;min-width:150px}.company-inventory .table{font-size:12px}.company-inventory .table th{font-size:10px;text-transform:uppercase;letter-spacing:.045em;white-space:nowrap;padding:13px 14px;background:rgba(100,116,139,.045)}.company-inventory .table td{padding:15px 14px;vertical-align:middle}.company-inventory .property-number{font-size:13px}.company-inventory .cell-note{display:block;margin-top:4px;color:var(--bs-secondary-color,#64748b);font-size:11px}.company-inventory .listing-pill{display:inline-flex;border-radius:6px;padding:5px 8px;margin:2px 0;font-size:10px;background:#eef2f6;color:#526173}.company-inventory .listing-pill.is-live{background:#e6f4ec;color:#166448}.company-inventory .listing-pill.is-pending{background:#fff4da;color:#8b6512}.company-inventory .source-tag{border:1px solid #d8e4df;border-radius:5px;padding:4px 7px;font-size:10px;color:#22634f}.company-inventory .company-footer{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:14px 16px}.company-inventory .company-action{display:flex;gap:5px;flex-wrap:wrap;min-width:115px}.company-inventory .btn-sm{font-size:11px}@media(max-width:575px){.company-inventory .company-header{align-items:flex-start}.company-inventory .company-stats{gap:8px}.company-inventory .company-stat{padding:10px;min-width:90px}.company-inventory .company-stat strong{font-size:20px}.company-inventory .company-stat span{font-size:10px}.company-inventory .company-toolbar{padding:12px;gap:8px}.company-inventory .company-toolbar select{flex:1}}
</style>
<div class="company-inventory">
<?php if($message=session()->getFlashdata('company_message')): ?><div class="alert alert-success"><?= esc($message) ?></div><?php endif ?>
<?php if($message=session()->getFlashdata('company_error')): ?><div class="alert alert-danger"><?= esc($message) ?></div><?php endif ?>
<div class="company-header"><div><h1 class="h3">Company Properties</h1><p class="company-subtitle">Selected SGC and Zalmi inventory, with current listing status.</p></div><a class="btn btn-outline-primary btn-sm text-nowrap" href="<?= site_url('admin/company-properties') ?>">Refresh</a></div>
<?php foreach($sections as$section):if($section['error']): ?><div class="alert alert-warning"><strong><?= esc($section['code']) ?>:</strong> <?= esc($section['error']) ?></div><?php endif;endforeach ?>
<div class="company-stats" aria-label="Loaded page summary"><div class="company-stat"><strong><?= count($rows) ?></strong><span>Properties loaded</span></div><div class="company-stat"><strong><?= $listed ?></strong><span>Publicly listed</span></div><div class="company-stat"><strong><?= count($rows)-$listed ?></strong><span>Not publicly listed</span></div></div>
<section class="card overflow-hidden"><div class="company-toolbar"><label class="visually-hidden" for="companySearch">Search loaded properties</label><input id="companySearch" class="form-control" type="search" placeholder="Search property, project or owner..."><label class="visually-hidden" for="companySource">ERP source</label><select id="companySource" class="form-select"><option value="">All ERP sources</option><option>SGC</option><option>ZALMI</option></select><label class="visually-hidden" for="companyListed">Listing status</label><select id="companyListed" class="form-select"><option value="">All listing statuses</option><option value="1">Listed</option><option value="0">Not publicly listed</option></select><?php if(can('resale_listings.view')): ?><a class="btn btn-outline-primary" href="<?= site_url('admin/listings') ?>">Property Listings</a><?php endif ?></div>
<div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>#</th><th>Property / Unit</th><th>ERP</th><th>Project / Head / Subhead</th><th>Size / Type</th><th>Current Owner</th><th>Inventory</th><th>Listing Status</th><th>Actions</th></tr></thead><tbody>
<?php foreach($rows as$i=>$row):
$number=trim((string)($row['property_no']??''));if($number==='')$number=trim((string)($row['plot_no']??''));if($number==='')$number=trim(implode('-',array_filter([$row['file_no_series']??'',$row['file_no']??''],static fn($v)=>$v!=='')));
$floor=trim((string)($row['floor']??''));if($floor==='')$floor=trim((string)($row['floor_no']??''));
$status=(string)($row['status']??'');$state=$row['owner_state']??'unavailable';$owner=$state==='current'?($row['owner_name']??''):['none'=>'No current booking','unconfirmed'=>'Unconfirmed','unavailable'=>'Not recorded'][$state]??'Not recorded';
$offers=$row['offers']??[];$isListed=(bool)array_filter($offers,static fn($offer)=>(int)$offer['is_public']===1);
?><tr class="company-property-row" data-source="<?= esc($row['source_code'],'attr') ?>" data-listed="<?= $isListed?'1':'0' ?>"><td><?= $i+1 ?></td><td><strong class="property-number"><?= esc($number!==''?$number:'Not recorded') ?></strong><?php if($floor!==''): ?><span class="cell-note"><?= esc($floor) ?></span><?php endif ?><span class="cell-note">Inventory #<?= esc($row['id']) ?></span></td><td><span class="source-tag"><?= esc($row['source_code']) ?></span></td><td><strong><?= esc($row['project_name']?:'Not mapped') ?></strong><span class="cell-note"><?= esc($row['head_name']??'') ?><?= !empty($row['subhead_name'])?' / '.esc($row['subhead_name']):'' ?></span></td><td><?= esc(($row['size_label']??'')!==''?$row['size_label']:($row['size']??'Not recorded')) ?><span class="cell-note"><?= esc(ucwords(str_replace('_',' ',$row['category']??''))) ?><?= !empty($row['nature'])?' / '.esc(ucfirst($row['nature'])):'' ?></span></td><td><?= esc($owner) ?><?php if($row['booking_id']??null): ?><span class="cell-note">Booking #<?= esc($row['booking_id']) ?></span><?php endif ?></td><td><?= esc(ucwords(str_replace('_',' ',$status!==''?$status:'Not recorded'))) ?><span class="cell-note"><?= esc($row['sector']??'?') ?> / <?= esc($row['block_no']??'?') ?></span></td><td><?php if(!$offers): ?><span class="listing-pill">Not listed</span><?php endif ?><?php foreach($offers as$offer): ?><div><span class="listing-pill <?= (int)$offer['is_public']?'is-live':($offer['review_state']==='under_review'?'is-pending':'') ?>"><?= $offer['listing_purpose']==='rent'?'Rent':'Sale' ?>: <?= (int)$offer['is_public']?'Listed':($offer['review_state']==='under_review'?'Under Review':'Not Public') ?></span><span class="cell-note"><?= esc(\App\Services\ListingReference::display($offer)) ?></span></div><?php endforeach ?></td><td><div class="company-action"><?php if($mayCreate): ?><a class="btn btn-sm btn-outline-primary" href="<?= esc(site_url('admin/company-properties/listing').'?'.http_build_query(['source'=>$row['source_id'],'property'=>$row['id']]),'attr') ?>">Create Listing</a><?php endif ?><?php if(can('resale_listings.view')):foreach($offers as$offer):$company=\App\Services\CompanyPropertyListing::owned($offer); ?><a class="btn btn-sm btn-outline-secondary" href="<?= site_url($company?'admin/company-properties/listings/'.$offer['id']:'admin/listings/'.$offer['id'].'/review') ?>"><?= $offer['listing_purpose']==='rent'?'Rent':'Sale' ?> Details</a><?php endforeach;endif ?></div></td></tr>
<?php endforeach ?><tr id="companyEmpty" <?= $rows?'hidden':'' ?>><td colspan="9" class="text-center py-4">No matching selected properties.</td></tr></tbody></table></div>
<div class="company-footer">
    <div class="d-flex flex-wrap gap-2 align-items-center">
        <span id="companyCount" class="text-muted small" aria-live="polite"><?= count($rows) ?> properties shown</span>
        <label class="visually-hidden" for="companyPageSize">Properties per page</label>
        <select id="companyPageSize" class="form-select form-select-sm w-auto">
            <option value="10">10 per page</option><option value="25">25 per page</option><option value="50">50 per page</option>
        </select>
        <nav id="companyPagination" class="flex-wrap gap-1" aria-label="Company properties pagination" hidden></nav>
    </div>
    <div class="d-flex flex-wrap gap-2"><?php foreach($sections as$section):if($section['more']):$params=service('request')->getGet();$params[strtolower($section['code']).'_after']=$section['next']; ?><a class="btn btn-sm btn-outline-primary" href="<?= esc(site_url('admin/company-properties').'?'.http_build_query($params),'attr') ?>">Next <?= esc($section['code']) ?></a><?php endif;endforeach ?></div></div></section></div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
(function () {
    const search = document.getElementById('companySearch');
    const source = document.getElementById('companySource');
    const listed = document.getElementById('companyListed');
    const size = document.getElementById('companyPageSize');
    const counter = document.getElementById('companyCount');
    const empty = document.getElementById('companyEmpty');
    const pagination = document.getElementById('companyPagination');
    const rows = Array.from(document.querySelectorAll('.company-property-row'));
    let page = 1;

    function addPageButton(label, target, active, disabled) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-sm ' + (active ? 'btn-primary' : 'btn-outline-secondary');
        button.textContent = label;
        button.disabled = disabled;
        if (active) button.setAttribute('aria-current', 'page');
        button.addEventListener('click', function () {
            page = target;
            render();
        });
        pagination.appendChild(button);
    }

    function render() {
        const query = search.value.trim().toLocaleLowerCase();
        const pageSize = Number(size.value);
        const filtered = rows.filter(function (row) {
            return (!source.value || row.dataset.source === source.value)
                && (!listed.value || row.dataset.listed === listed.value)
                && (!query || row.textContent.toLocaleLowerCase().includes(query));
        });
        const total = filtered.length;
        const pageCount = Math.max(1, Math.ceil(total / pageSize));
        const start = (page - 1) * pageSize;
        const visible = new Set(filtered.slice(start, start + pageSize));
        rows.forEach(function (row) { row.hidden = !visible.has(row); });
        empty.hidden = total > 0;
        counter.textContent = total
            ? 'Showing ' + (start + 1) + '–' + (start + visible.size) + ' of ' + total + ' matching properties'
            : '0 matching properties';

        pagination.replaceChildren();
        pagination.hidden = pageCount <= 1;
        pagination.classList.toggle('d-flex', pageCount > 1);
        if (pageCount <= 1) return;
        addPageButton('Previous', page - 1, false, page === 1);
        for (let number = 1; number <= pageCount; number++) {
            addPageButton(String(number), number, number === page, number === page);
        }
        addPageButton('Next', page + 1, false, page === pageCount);
    }

    function resetPage() {
        page = 1;
        render();
    }
    search.addEventListener('input', resetPage);
    [source, listed, size].forEach(function (control) { control.addEventListener('change', resetPage); });
    render();
}());
</script>
<?= $this->endSection() ?>
