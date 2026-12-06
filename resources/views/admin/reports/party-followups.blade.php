@extends('admin.layout.layout')
@section('title', 'Party Follow-up Report | Trackag')
@push('styles')
<style>
.party-followups .followup-calendar{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:3px;text-align:center}.party-followups .calendar-day{min-height:42px;padding:3px;font-size:.8rem}.party-followups .calendar-day small{display:block}.party-followups .report-filters{background:#edf5ff}
.party-followups .metric{border:0;height:100%;margin-bottom:0}
.party-followups .metric strong{color:var(--bs-primary);font-size:1.75rem}
.party-followups summary{cursor:pointer;display:flex;justify-content:space-between;align-items:center;gap:12px;list-style:none}
.party-followups summary::after{content:'⌄';margin-left:auto}
.party-followups details:not([open]) summary::after{content:'›'}
.party-followups .table{font-size:.875rem}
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
<div class="app-content-header"><div class="container-fluid d-flex flex-wrap align-items-center justify-content-between gap-2"><div><h4 class="mb-1">Party Follow-up Report</h4><p class="text-muted small mb-0">Date-wise and party-wise follow-ups</p></div><span class="text-muted small">Updated {{ \Carbon\Carbon::parse($data['generated_at'])->format('d M Y, h:i A') }}</span></div></div>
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
<div class="col-md-4 d-flex gap-2 align-items-end"><a href="{{ route('party-followups') }}" class="btn btn-outline-secondary">Reset</a><a href="{{ request()->fullUrlWithQuery(['export'=>'csv']) }}" class="btn btn-outline-success">Export CSV</a></div>
<div class="col-md-2 d-flex align-items-end"><button class="btn btn-success">Show report</button></div></div></form>
<div class="d-flex flex-wrap gap-3 mb-3 small"><span>Unique parties: <strong>{{ $data['summary']['unique_parties'] }}</strong></span><span class="text-success">Done: <strong>{{ $data['summary']['done'] }}</strong></span><span>Pending: <strong>{{ $data['summary']['pending'] }}</strong></span><span class="text-danger">Overdue pending: <strong>{{ $data['summary']['overdue_pending'] }}</strong></span></div>
<div class="row row-cols-2 row-cols-md-3 row-cols-xl-5 g-3 mb-3">@foreach(['total'=>'Total follow-ups','today'=>'Due today','tomorrow'=>'Due tomorrow','this_week'=>'This week','this_month'=>'This month'] as $key=>$label)<div class="col"><div class="card card-body metric bg-primary-subtle"><span>{{ $label }}</span><strong class="fs-3">{{ $data['summary'][$key] }}</strong></div></div>@endforeach</div>
<div class="d-flex gap-2 mb-3 view-controls no-print"><button type="button" class="btn btn-outline-primary" onclick="document.querySelectorAll('.date-group').forEach(e=>e.hidden=false);document.getElementById('party-view').hidden=true">Date-wise view</button><button type="button" class="btn btn-outline-primary" onclick="document.querySelectorAll('.date-group').forEach(e=>e.hidden=true);document.getElementById('party-view').hidden=false">Party-wise view</button><button type="button" class="btn btn-outline-secondary" onclick="window.print()">Print / Save PDF</button></div>
<div class="row g-3"><div class="col-lg-9">
@forelse($data['groups'] as $date=>$rows)
<details id="followup-{{ $date }}" open class="card mb-3 date-group"><summary class="card-header fw-bold">{{ \Carbon\Carbon::parse($date)->format('d M Y — l') }} <span class="badge bg-success">{{ count($rows) }} follow-ups</span></summary><div class="table-responsive"><table class="table table-striped mb-0"><thead><tr><th>Party</th><th>Code</th><th>Location</th><th>Employee</th><th>Source visit date</th><th>Follow-up</th><th>Visit status</th><th>Remarks</th></tr></thead><tbody>@foreach($rows as $row)<tr><td>{{ $row['party_name'] }}</td><td>{{ $row['party_code'] }}</td><td>{{ $row['city'] }}, {{ $row['state'] }}</td><td>{{ $row['employee_name'] }}</td><td>{{ $row['last_visit_date'] }}</td><td>{{ ucfirst($row['status']) }}</td><td><span class="badge {{ $row['visit_status']==='done'?'bg-success':'bg-warning text-dark' }}">{{ ucfirst($row['visit_status']) }}</span></td><td>{{ $row['remarks'] ?: '—' }}</td></tr>@endforeach</tbody></table></div></details>
@empty<div class="alert alert-info">No follow-ups match these filters.</div>@endforelse
<div id="party-view" hidden>@foreach(collect($data['items'])->groupBy('party_id') as $rows)<div class="card card-body mb-2"><strong>{{ $rows->first()['party_name'] }}</strong>@foreach($rows as $row)<div>{{ $row['followup_date'] }} · {{ $row['employee_name'] }} · {{ $row['visit_status'] }}</div>@endforeach</div>@endforeach</div>
</div><aside class="col-lg-3"><div class="card card-body mb-3"><h5><i class="bi bi-calendar3 me-2"></i>Follow-up Calendar</h5><div class="d-flex align-items-center justify-content-between my-2"><button type="button" id="calendar-prev" class="btn btn-sm btn-outline-secondary" aria-label="Previous month">‹</button><strong id="calendar-month" aria-live="polite"></strong><button type="button" id="calendar-next" class="btn btn-sm btn-outline-secondary" aria-label="Next month">›</button></div><div class="followup-calendar" id="followup-calendar"></div><small class="text-muted mt-2">Counts reflect the selected filters. Select a highlighted day to view its follow-ups.</small></div><div class="card card-body"><h5>Follow-up dates</h5>@foreach($data['dates'] as $date=>$count)<div class="d-flex justify-content-between border-bottom py-2"><span>{{ $date }}</span><strong>{{ $count }}</strong></div>@endforeach<small class="text-muted mt-3">Done means the assigned employee completed a visit to that party on the due date. Counts reflect the selected filters. Each recorded follow-up is counted separately.</small></div></aside></div>
</div></div></main>
<script>
(() => {
    const counts = @json($data['dates']);
    const start = @json($data['start_date']);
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
            button.className='btn calendar-day '+(count?'btn-success':'btn-light');
            button.textContent=day;button.disabled=!count;
            button.setAttribute('aria-label',key+': '+count+' follow-ups');
            if(count){const badge=document.createElement('small');badge.textContent=count;button.append(badge);}
            button.onclick=()=>{document.getElementById('party-view').hidden=true;document.querySelectorAll('.date-group').forEach(e=>e.hidden=false);const group=document.getElementById('followup-'+key);if(group){group.open=true;group.scrollIntoView({behavior:'smooth',block:'start'});}};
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
