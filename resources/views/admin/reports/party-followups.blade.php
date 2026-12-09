@extends('admin.layout.layout')
@section('title', 'Party Follow-up Report | Trackag')
@push('styles')
<style>
.party-followups{font-size:1.0625rem;line-height:1.6}
.party-followups .form-control,.party-followups .form-select,.party-followups .btn{font-size:1rem}
.party-followups .small{font-size:1rem}
.party-followups .badge{font-size:.9375rem}
.party-followups .report-filters{background:#edf5ff}
.party-followups .metric{border:0;height:100%;margin-bottom:0}
.party-followups .metric strong{color:var(--bs-primary);font-size:1.75rem}
.party-followups summary{font-size:1.125rem;cursor:pointer;display:flex;justify-content:space-between;align-items:center;gap:12px;list-style:none}
.party-followups summary::after{content:'⌄';margin-left:auto}
.party-followups details:not([open]) summary::after{content:'›'}
.party-followups .table{font-size:1.0625rem;border-color:var(--bs-border-color)}
.party-followups .table thead th{font-weight:600;color:var(--bs-emphasis-color);border-bottom:2px solid var(--bs-primary)}
.party-followups .table tbody td:first-child{font-weight:600;min-width:180px}
.party-followups .table .badge{white-space:nowrap;padding:.45em .75em;font-weight:600}
.party-followups .table tbody tr:hover{--bs-table-hover-bg:var(--bs-primary-bg-subtle)}
.party-followups .table td{min-width:100px}
.party-followups .table td:last-child{min-width:160px;max-width:320px;overflow-wrap:anywhere}
.party-followups .table thead th{background:#e3f3e4;white-space:nowrap;padding:.8rem;vertical-align:middle}
.party-followups .table td{padding:.8rem;vertical-align:middle}
.party-followups [hidden]{display:none!important}
.party-followups .view-controls{flex-wrap:wrap}
@media(max-width:575.98px){.party-followups .view-controls .btn{flex:1 1 auto}.party-followups summary{font-size:1.0625rem;flex-wrap:wrap}}
@media print{.app-header,.app-sidebar,.app-footer,.party-followups .no-print{display:none!important}.party-followups{margin:0!important}.party-followups .table-responsive{overflow:visible}.party-followups .card{break-inside:avoid}}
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
<div class="col-md-3"><label class="form-label" for="followup-search">Party name</label><input id="followup-search" class="form-control" name="search" maxlength="100" value="{{ request('search') }}" placeholder="Search parties"></div>
<div class="col-md-2"><label class="form-label" for="visit-status">Visit status</label><select id="visit-status" class="form-select" name="visit_status"><option value="">All visits</option>@foreach(['pending','done'] as $status)<option value="{{ $status }}" @selected(request('visit_status') === $status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
<div class="col-md-4 d-flex gap-2 align-items-end"><a href="{{ route('party-followups') }}" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2" title="Clear all filters and restore the current month in date-wise view"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>Reset to Default</a></div>
<div class="col-md-2 d-flex align-items-end"><button class="btn btn-success">Show report</button></div></div></form>
<div class="d-flex flex-wrap gap-3 mb-3 small"><span>Unique parties: <strong>{{ $data['summary']['unique_parties'] }}</strong></span><span class="text-success">Done: <strong>{{ $data['summary']['done'] }}</strong></span><span>Pending: <strong>{{ $data['summary']['pending'] }}</strong></span><span class="text-danger">Overdue pending: <strong>{{ $data['summary']['overdue_pending'] }}</strong></span></div>
<div class="row row-cols-2 row-cols-md-3 row-cols-xl-5 g-3 mb-3">@foreach(['total'=>'Total follow-ups','today'=>'Due today','tomorrow'=>'Due tomorrow','this_week'=>'This week','this_month'=>'This month'] as $key=>$label)<div class="col"><div class="card card-body metric bg-primary-subtle"><span>{{ $label }}</span><strong class="fs-3">{{ $data['summary'][$key] }}</strong></div></div>@endforeach</div>
<div class="d-flex gap-2 mb-3 view-controls no-print"><button type="button" id="followup-expand-toggle" class="btn btn-outline-primary d-inline-flex align-items-center gap-2" aria-expanded="true"><i class="bi bi-arrows-collapse" aria-hidden="true"></i><span>Collapse All</span></button><button type="button" class="btn btn-outline-primary" onclick="document.querySelectorAll('.date-group').forEach(e=>e.hidden=false);document.getElementById('party-view').hidden=true">Date-wise view</button><button type="button" class="btn btn-outline-primary" onclick="document.querySelectorAll('.date-group').forEach(e=>e.hidden=true);document.getElementById('party-view').hidden=false">Party-wise view</button></div>
<div class="row g-3"><div class="col-12">
@forelse($data['groups'] as $date=>$rows)
<details id="followup-{{ $date }}" open class="card mb-3 date-group">@php
$groupDate = \Carbon\Carbon::parse($date);
$groupToday = \Carbon\Carbon::today();
$groupLabel = $groupDate->isSameDay($groupToday) ? 'Today' : ($groupDate->lt($groupToday) ? 'Past' : 'Upcoming');
$groupTone = $groupLabel === 'Today' ? 'warning' : ($groupLabel === 'Past' ? 'danger' : 'primary');
@endphp
<summary class="card-header fw-bold"><span><i class="bi bi-calendar-event me-2 text-{{ $groupTone }}" aria-hidden="true"></i>{{ $groupDate->format('d M Y — l') }}</span><span class="badge rounded-pill bg-{{ $groupTone }}-subtle text-{{ $groupTone }}-emphasis">{{ $groupLabel }}</span> <span class="badge bg-primary-subtle text-primary">{{ count($rows) }} follow-ups</span></summary><div class="table-responsive"><table class="table table-striped table-hover table-bordered align-middle mb-0"><thead><tr><th scope="col">Party</th><th>Location</th><th>Employee</th><th title="Visit where this follow-up was recorded">Last Visit Date</th><th>Follow Up Status</th><th>Visit status</th><th>Remarks</th></tr></thead><tbody>@foreach($rows as $row)<tr><td>{{ $row['party_name'] ?: 'Unavailable party' }}</td><td>{{ collect([$row['city'], $row['state']])->filter()->implode(', ') ?: '—' }}</td><td>{{ $row['employee_name'] ?: 'Unavailable employee' }}</td><td>{{ $row['last_visit_date'] }}</td><td><span class="badge rounded-pill {{ ['overdue'=>'bg-danger-subtle text-danger','today'=>'bg-warning-subtle text-warning-emphasis','tomorrow'=>'bg-info-subtle text-info-emphasis','upcoming'=>'bg-primary-subtle text-primary'][$row['status']] ?? 'bg-secondary-subtle text-secondary' }}">{{ ['overdue'=>'Overdue','today'=>'Due Today','tomorrow'=>'Due Tomorrow','upcoming'=>'Upcoming'][$row['status']] ?? ucfirst($row['status']) }}</span></td><td><span class="badge {{ $row['visit_status']==='done'?'bg-success':'bg-warning text-dark' }}">{{ ucfirst($row['visit_status']) }}</span></td><td>{{ $row['remarks'] ?: '—' }}</td></tr>@endforeach</tbody></table></div></details>
@empty<div class="alert alert-info">No follow-ups match these filters.</div>@endforelse
<div id="party-view" hidden>
@forelse(collect($data['items'])->groupBy('party_id') as $rows)
<div class="card border-0 shadow-sm mb-3"><div class="card-header bg-primary-subtle d-flex align-items-center gap-2"><i class="bi bi-shop text-primary" aria-hidden="true"></i><strong>{{ $rows->first()['party_name'] ?: 'Unavailable party' }}</strong><span class="badge bg-primary ms-auto">{{ count($rows) }} follow-ups</span></div>
<div class="table-responsive"><table class="table table-striped table-hover table-bordered align-middle mb-0"><thead><tr><th scope="col">Follow-up Date</th><th scope="col">Employee</th><th scope="col">Last Visit Date</th><th scope="col">Follow Up Status</th><th scope="col">Visit Status</th><th scope="col">Remarks</th></tr></thead><tbody>
@foreach($rows as $row)
<tr><td>{{ \Carbon\Carbon::parse($row['followup_date'])->format('d M Y') }}</td><td>{{ $row['employee_name'] ?: 'Unavailable employee' }}</td><td>{{ $row['last_visit_date'] ?: '—' }}</td><td><span class="badge rounded-pill {{ ['overdue'=>'bg-danger-subtle text-danger','today'=>'bg-warning-subtle text-warning-emphasis','tomorrow'=>'bg-info-subtle text-info-emphasis','upcoming'=>'bg-primary-subtle text-primary'][$row['status']] }}">{{ ['overdue'=>'Overdue','today'=>'Due Today','tomorrow'=>'Due Tomorrow','upcoming'=>'Upcoming'][$row['status']] }}</span></td><td><span class="badge rounded-pill {{ $row['visit_status'] === 'done' ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' }}">{{ ucfirst($row['visit_status']) }}</span></td><td>{{ $row['remarks'] ?: '—' }}</td></tr>
@endforeach
</tbody></table></div></div>
@empty<div class="alert alert-info">No parties match these filters.</div>@endforelse
</div>
</div></div>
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
})();
</script>
@endsection
