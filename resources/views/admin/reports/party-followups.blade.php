@extends('admin.layout.layout')
@section('title', 'Party Follow-up Report | Trackag')
@push('styles')
<style>
.party-followups .followup-calendar{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:3px;text-align:center}.party-followups .calendar-day{min-height:42px;padding:3px;font-size:.8rem}.party-followups .calendar-day small{display:block}.party-followups .report-filters{background:#edf5ff}
.party-followups .followup-date-link:hover{background:var(--bs-tertiary-bg);border-color:var(--bs-primary)!important}.party-followups .followup-date-link:focus-visible{outline:2px solid var(--bs-primary);outline-offset:2px}
.party-followups .calendar-today{box-shadow:inset 0 0 0 2px var(--bs-primary)}.party-followups .calendar-day[aria-pressed="true"]{outline:2px solid var(--bs-primary);outline-offset:1px}.party-followups .calendar-day:disabled{opacity:.65}.party-followups .calendar-day small{font-weight:700}
.party-followups .metric{border:0;height:100%;margin-bottom:0}
.party-followups .metric strong{color:var(--bs-primary);font-size:1.75rem}
.party-followups summary{cursor:pointer;display:flex;justify-content:space-between;align-items:center;gap:12px;list-style:none}
.party-followups summary::after{content:'⌄';margin-left:auto}
.party-followups details:not([open]) summary::after{content:'›'}
.party-followups .table{font-size:.875rem;border-color:var(--bs-border-color)}
.party-followups .table thead th{font-weight:600;color:var(--bs-emphasis-color);border-bottom:2px solid var(--bs-primary)}
.party-followups .table tbody td:first-child{font-weight:600;min-width:180px}
.party-followups .table td:nth-child(2){white-space:nowrap;color:var(--bs-primary);font-weight:500}
.party-followups .table .badge{white-space:nowrap;padding:.45em .75em;font-weight:600}
.party-followups .table tbody tr:hover{--bs-table-hover-bg:var(--bs-primary-bg-subtle)}
.party-followups .table td{min-width:100px}
.party-followups .table td:last-child{min-width:160px;max-width:320px;overflow-wrap:anywhere}
.party-followups .table thead th{background:#e3f3e4;white-space:nowrap;padding:.8rem;vertical-align:middle}
.party-followups .table td{padding:.8rem;vertical-align:middle}
.party-followups [hidden]{display:none!important}
.party-followups .view-controls{flex-wrap:wrap}
@media(max-width:575.98px){.party-followups .view-controls .btn{flex:1 1 auto}.party-followups summary{font-size:.9rem;flex-wrap:wrap}}
@media print{.app-header,.app-sidebar,.app-footer,.party-followups .no-print{display:none!important}.party-followups{margin:0!important}.party-followups .table-responsive{overflow:visible}.party-followups .col-lg-9{width:100%}.party-followups aside{display:none}.party-followups .card{break-inside:avoid}}
</style>
@endpush
@section('content')
<main class="app-main party-followups">
<div class="app-content-header"><div class="container-fluid"><div class="card border-0 shadow-sm mb-0"><div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3"><div class="d-flex align-items-center gap-3"><span class="bg-primary-subtle text-primary rounded p-3"><i class="bi bi-calendar2-check fs-3" aria-hidden="true"></i></span><div><h4 class="mb-1">Party Follow-up Report</h4><span class="badge bg-primary-subtle text-primary"><i class="bi bi-calendar-range me-1" aria-hidden="true"></i>{{ \Carbon\Carbon::parse($data['start_date'])->format('d M Y') }} – {{ \Carbon\Carbon::parse($data['end_date'])->format('d M Y') }}</span></div></div><div class="d-flex align-items-center gap-2"><span class="text-muted small"><i class="bi bi-clock-history me-1" aria-hidden="true"></i>Updated {{ \Carbon\Carbon::parse($data['generated_at'])->format('d M Y, h:i A T') }}</span><a href="{{ request()->fullUrlWithQuery(['export'=>null]) }}" class="btn btn-outline-primary btn-sm" aria-label="Refresh report"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i></a></div></div></div></div></div>
<div class="app-content"><div class="container-fluid">
@if(!($data['available'] ?? true))
<div class="alert alert-warning" role="alert"><strong>Follow-up report unavailable: required data fields are missing.</strong><p class="mb-1">This database is not ready for this report. No records have been changed. The empty report below does not mean there are no follow-ups.</p><ul class="mb-0">@foreach($data['missing_fields'] as $field)<li>{{ $field }}</li>@endforeach</ul></div>
@endif

<form class="card card-body report-filters no-print mb-3" method="get" action="{{ route('party-followups') }}"><div class="row g-2">
<div class="col-md-2"><label class="form-label">From date</label><input class="form-control" type="date" name="start_date" value="{{ $data['start_date'] }}" required></div>
<div class="col-md-2"><label class="form-label">To date</label><input class="form-control" type="date" name="end_date" value="{{ $data['end_date'] }}" required></div>
<div class="col-md-2"><label class="form-label">Employee</label><select class="form-select" name="employee_id"><option value="">All employees</option>@foreach($data['employees'] as $employee)<option value="{{ $employee['id'] }}" @selected(request('employee_id') == $employee['id'])>{{ $employee['name'] }}</option>@endforeach</select></div>
<div class="col-md-2"><label class="form-label" for="followup-state">State</label><select id="followup-state" class="form-select" name="state_id"><option value="">All states</option>@foreach($data['states'] as $state)<option value="{{ $state['id'] }}" @selected(request('state_id') == $state['id'])>{{ $state['name'] }}</option>@endforeach</select></div>
<div class="col-md-2"><label class="form-label">Follow-up status</label><select class="form-select" name="status"><option value="">All follow-ups</option>@foreach(['overdue','today','tomorrow','upcoming'] as $status)<option @selected(request('status') == $status) value="{{ $status }}">{{ ucfirst($status) }}</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label" for="followup-search">Party name / code</label><input id="followup-search" class="form-control" name="search" maxlength="100" value="{{ request('search') }}" placeholder="Search parties"></div>
<div class="col-md-2"><label class="form-label" for="visit-status">Visit status</label><select id="visit-status" class="form-select" name="visit_status"><option value="">All visits</option>@foreach(['pending','done'] as $status)<option value="{{ $status }}" @selected(request('visit_status') === $status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
<div class="col-md-4 d-flex gap-2 align-items-end"><a href="{{ route('party-followups') }}" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2" title="Clear all filters and restore the current month in date-wise view"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>Reset to Default</a><a href="{{ request()->fullUrlWithQuery(['export'=>'csv']) }}" class="btn btn-success d-inline-flex align-items-center gap-2" title="Download all rows matching the current filters"><i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i>Export All CSV</a></div>
<div class="col-md-2 d-flex align-items-end"><button class="btn btn-success">Show report</button></div></div></form>
<div class="d-flex flex-wrap gap-3 mb-3 small"><span>Unique parties: <strong>{{ $data['summary']['unique_parties'] }}</strong></span><span class="text-success">Done: <strong>{{ $data['summary']['done'] }}</strong></span><span>Pending: <strong>{{ $data['summary']['pending'] }}</strong></span><span class="text-danger">Overdue pending: <strong>{{ $data['summary']['overdue_pending'] }}</strong></span></div>
<div class="row row-cols-2 row-cols-md-3 row-cols-xl-5 g-3 mb-3">@foreach(['total'=>'Total follow-ups','today'=>'Due today','tomorrow'=>'Due tomorrow','this_week'=>'This week','this_month'=>'This month'] as $key=>$label)<div class="col"><div class="card card-body metric bg-primary-subtle"><span>{{ $label }}</span><strong class="fs-3">{{ $data['summary'][$key] }}</strong></div></div>@endforeach</div>
<div class="d-flex gap-2 mb-3 view-controls no-print"><button type="button" id="followup-expand-toggle" class="btn btn-outline-primary d-inline-flex align-items-center gap-2" aria-expanded="true"><i class="bi bi-arrows-collapse" aria-hidden="true"></i><span>Collapse All</span></button><button type="button" class="btn btn-outline-primary" onclick="document.querySelectorAll('.date-group').forEach(e=>e.hidden=false);document.getElementById('party-view').hidden=true">Date-wise view</button><button type="button" class="btn btn-outline-primary" onclick="document.querySelectorAll('.date-group').forEach(e=>e.hidden=true);document.getElementById('party-view').hidden=false">Party-wise view</button></div>
<div class="row g-3"><div class="col-lg-9">
@forelse($data['groups'] as $date=>$rows)
<details id="followup-{{ $date }}" open class="card mb-3 date-group">@php
$groupDate = \Carbon\Carbon::parse($date);
$groupToday = \Carbon\Carbon::today();
$groupLabel = $groupDate->isSameDay($groupToday) ? 'Today' : ($groupDate->lt($groupToday) ? 'Past' : 'Upcoming');
$groupTone = $groupLabel === 'Today' ? 'warning' : ($groupLabel === 'Past' ? 'danger' : 'primary');
@endphp
<summary class="card-header fw-bold"><span><i class="bi bi-calendar-event me-2 text-{{ $groupTone }}" aria-hidden="true"></i>{{ $groupDate->format('d M Y — l') }}</span><span class="badge rounded-pill bg-{{ $groupTone }}-subtle text-{{ $groupTone }}-emphasis">{{ $groupLabel }}</span> <span class="badge bg-primary-subtle text-primary">{{ count($rows) }} follow-ups</span></summary><div class="table-responsive"><table class="table table-striped table-hover table-bordered align-middle mb-0"><thead><tr><th scope="col">Party</th><th>Party Code</th><th>Location</th><th>Employee</th><th title="Visit where this follow-up was recorded">Last Visit Date</th><th>Follow Up Status</th><th>Visit status</th><th>Remarks</th></tr></thead><tbody>@foreach($rows as $row)<tr><td>{{ $row['party_name'] ?: 'Unavailable party' }}</td><td>{{ $row['party_code'] ?: '—' }}</td><td>{{ collect([$row['city'], $row['state']])->filter()->implode(', ') ?: '—' }}</td><td>{{ $row['employee_name'] ?: 'Unavailable employee' }}</td><td>{{ $row['last_visit_date'] }}</td><td><span class="badge rounded-pill {{ ['overdue'=>'bg-danger-subtle text-danger','today'=>'bg-warning-subtle text-warning-emphasis','tomorrow'=>'bg-info-subtle text-info-emphasis','upcoming'=>'bg-primary-subtle text-primary'][$row['status']] ?? 'bg-secondary-subtle text-secondary' }}">{{ ['overdue'=>'Overdue','today'=>'Due Today','tomorrow'=>'Due Tomorrow','upcoming'=>'Upcoming'][$row['status']] ?? ucfirst($row['status']) }}</span></td><td><span class="badge {{ $row['visit_status']==='done'?'bg-success':'bg-warning text-dark' }}">{{ ucfirst($row['visit_status']) }}</span></td><td>{{ $row['remarks'] ?: '—' }}</td></tr>@endforeach</tbody></table></div></details>
@empty<div class="alert alert-info">No follow-ups match these filters.</div>@endforelse
<div id="party-view" hidden>
@forelse(collect($data['items'])->groupBy('party_id') as $rows)
<div class="card border-0 shadow-sm mb-3"><div class="card-header bg-primary-subtle d-flex align-items-center gap-2"><i class="bi bi-shop text-primary" aria-hidden="true"></i><strong>{{ $rows->first()['party_name'] ?: 'Unavailable party' }}</strong><span class="badge bg-primary ms-auto">{{ count($rows) }} follow-ups</span></div>
<div class="table-responsive"><table class="table table-striped table-hover table-bordered align-middle mb-0"><thead><tr><th scope="col">Follow-up Date</th><th scope="col">Party Code</th><th scope="col">Employee</th><th scope="col">Last Visit Date</th><th scope="col">Follow Up Status</th><th scope="col">Visit Status</th><th scope="col">Remarks</th></tr></thead><tbody>
@foreach($rows as $row)
<tr><td>{{ \Carbon\Carbon::parse($row['followup_date'])->format('d M Y') }}</td><td>{{ $row['party_code'] ?: '—' }}</td><td>{{ $row['employee_name'] ?: 'Unavailable employee' }}</td><td>{{ $row['last_visit_date'] ?: '—' }}</td><td><span class="badge rounded-pill {{ ['overdue'=>'bg-danger-subtle text-danger','today'=>'bg-warning-subtle text-warning-emphasis','tomorrow'=>'bg-info-subtle text-info-emphasis','upcoming'=>'bg-primary-subtle text-primary'][$row['status']] }}">{{ ['overdue'=>'Overdue','today'=>'Due Today','tomorrow'=>'Due Tomorrow','upcoming'=>'Upcoming'][$row['status']] }}</span></td><td><span class="badge rounded-pill {{ $row['visit_status'] === 'done' ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' }}">{{ ucfirst($row['visit_status']) }}</span></td><td>{{ $row['remarks'] ?: '—' }}</td></tr>
@endforeach
</tbody></table></div></div>
@empty<div class="alert alert-info">No parties match these filters.</div>@endforelse
</div>
</div><aside class="col-lg-3"><div class="card border-0 shadow-sm mb-3"><div class="card-header bg-primary-subtle border-0"><h5 class="mb-0 text-primary"><i class="bi bi-calendar3 me-2" aria-hidden="true"></i>Follow-up Calendar</h5></div><div class="card-body"><div class="d-flex align-items-center justify-content-between my-2"><button type="button" id="calendar-prev" class="btn btn-sm btn-outline-secondary" aria-label="Previous month">‹</button><strong id="calendar-month" aria-live="polite"></strong><button type="button" id="calendar-next" class="btn btn-sm btn-outline-secondary" aria-label="Next month">›</button></div><div class="followup-calendar" id="followup-calendar"></div><div class="d-flex flex-wrap gap-2 mt-2 small"><span class="badge bg-danger-subtle text-danger">Overdue</span><span class="badge bg-warning-subtle text-warning-emphasis">Today</span><span class="badge bg-info-subtle text-info-emphasis">Tomorrow</span><span class="badge bg-primary-subtle text-primary">Upcoming</span></div></div></div><div class="card border-0 shadow-sm"><div class="card-header bg-primary-subtle border-0"><h5 class="mb-0 d-flex align-items-center gap-2 text-primary"><i class="bi bi-calendar2-week" aria-hidden="true"></i>Follow-up Dates</h5></div><div class="card-body">
@forelse($data['dates'] as $date=>$count)
@php
$due = \Carbon\Carbon::parse($date);
$todayDate = \Carbon\Carbon::today();
$tone = $due->lt($todayDate) ? 'danger' : ($due->isSameDay($todayDate) ? 'warning' : ($due->isSameDay($todayDate->copy()->addDay()) ? 'info' : 'primary'));
$caption = $due->isSameDay($todayDate) ? 'Today' : ($due->isSameDay($todayDate->copy()->addDay()) ? 'Tomorrow' : $due->format('l'));
@endphp
<a href="#followup-{{ $date }}" class="followup-date-link d-flex align-items-center gap-3 p-2 mb-2 rounded border text-decoration-none text-body" onclick="event.preventDefault();document.getElementById('party-view').hidden=true;document.querySelectorAll('.date-group').forEach(e=>e.hidden=false);const target=document.getElementById('followup-{{ $date }}');if(target){target.open=true;target.scrollIntoView({behavior:'smooth',block:'start'});}">
<span class="rounded p-2 bg-{{ $tone }}-subtle text-{{ $tone }}"><i class="bi bi-calendar-check fs-5" aria-hidden="true"></i></span>
<span class="flex-grow-1"><strong class="d-block small">{{ $due->format('d M Y') }}</strong><span class="text-muted small">{{ $caption }}</span></span>
<span class="badge rounded-pill bg-{{ $tone }}-subtle text-{{ $tone }}-emphasis">{{ $count }} {{ $count == 1 ? 'follow-up' : 'follow-ups' }}</span>
</a>
@empty
<div class="text-center text-muted py-3"><i class="bi bi-calendar-x fs-3 d-block mb-2" aria-hidden="true"></i>No follow-up dates in this selection.</div>
@endforelse
</div></div></aside></div>
</div></div></main>
<script>
(() => {
    const expandToggle = document.getElementById('followup-expand-toggle');
    const groups = [...document.querySelectorAll('.date-group')];
    function syncExpandToggle() {
        const allOpen = groups.length > 0 && groups.every(group => group.open);
        expandToggle.disabled = groups.length === 0;
        expandToggle.setAttribute('aria-expanded', String(allOpen));
        expandToggle.querySelector('span').textContent = allOpen ? 'Collapse All' : 'Expand All';
        expandToggle.querySelector('i').className = allOpen ? 'bi bi-arrows-collapse' : 'bi bi-arrows-expand';
    }
    expandToggle.addEventListener('click', () => {
        const open = !groups.every(group => group.open);
        document.getElementById('party-view').hidden = true;
        groups.forEach(group => { group.hidden = false; group.open = open; });
        syncExpandToggle();
    });
    groups.forEach(group => group.addEventListener('toggle', syncExpandToggle));
    syncExpandToggle();
    const counts = @json($data['dates']);
    const start = @json($data['start_date']);
    const reportToday = @json(\Carbon\Carbon::today()->toDateString());
    const reportTomorrow = @json(\Carbon\Carbon::tomorrow()->toDateString());
    let month = new Date(Number(start.slice(0,4)), Number(start.slice(5,7))-1, 1);
    const grid = document.getElementById('followup-calendar');
    function render() {
        document.getElementById('calendar-month').textContent = month.toLocaleDateString('en', {month:'long', year:'numeric'});
        grid.replaceChildren();
        ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'].forEach(label => { const cell=document.createElement('small');cell.textContent=label;grid.append(cell); });
        for(let i=0;i<month.getDay();i++) grid.append(document.createElement('span'));
        const days=new Date(month.getFullYear(),month.getMonth()+1,0).getDate();
        for(let day=1;day<=days;day++) {
            const key=month.getFullYear()+'-'+String(month.getMonth()+1).padStart(2,'0')+'-'+String(day).padStart(2,'0');
            const count=counts[key] || 0;
            const button=document.createElement('button');button.type='button';
            const tone = key < reportToday ? 'danger' : (key === reportToday ? 'warning' : (key === reportTomorrow ? 'info' : 'primary'));
            button.className='btn calendar-day rounded '+(count?'bg-'+tone+'-subtle text-'+tone+'-emphasis':'btn-light text-muted');
            if(key===reportToday){button.classList.add('calendar-today');button.setAttribute('aria-current','date');}
            button.setAttribute('aria-pressed','false');
            button.textContent=day;button.disabled=!count;
            button.setAttribute('aria-label',key+': '+count+' follow-ups');
            if(count){const badge=document.createElement('small');badge.textContent=count;button.append(badge);}
            button.onclick=()=>{grid.querySelectorAll('[aria-pressed]').forEach(cell=>cell.setAttribute('aria-pressed','false'));button.setAttribute('aria-pressed','true');document.getElementById('party-view').hidden=true;document.querySelectorAll('.date-group').forEach(e=>e.hidden=false);const group=document.getElementById('followup-'+key);if(group){group.open=true;group.scrollIntoView({behavior:'smooth',block:'start'});}};
            grid.append(button);
        }
    }
    document.getElementById('calendar-prev').onclick=()=>{month.setMonth(month.getMonth()-1);render();};
    document.getElementById('calendar-next').onclick=()=>{month.setMonth(month.getMonth()+1);render();};
    const end = @json($data['end_date']);
    const originalRender = render;
    function updateNavigation() {
        const firstMonth = start.slice(0,7), lastMonth = end.slice(0,7);
        const current = month.getFullYear()+'-'+String(month.getMonth()+1).padStart(2,'0');
        document.getElementById('calendar-prev').disabled=current<=firstMonth;
        document.getElementById('calendar-next').disabled=current>=lastMonth;
    }
    document.getElementById('calendar-prev').onclick=()=>{month.setMonth(month.getMonth()-1);originalRender();updateNavigation();};
    document.getElementById('calendar-next').onclick=()=>{month.setMonth(month.getMonth()+1);originalRender();updateNavigation();};
    render();updateNavigation();
})();
</script>
@endsection
