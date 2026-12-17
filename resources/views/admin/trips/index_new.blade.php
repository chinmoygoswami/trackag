@extends('admin.layout.layout')
<style>
    .trip-type-group {
    display: flex;
    gap: 12px;
    margin-top: 10px;
}

/* Base button look */
.trip-type-btn {
    padding: 10px 20px;
    border-radius: 8px;
    border: 2px solid transparent;
    cursor: pointer;
    font-weight: 600;
    background: #e9e9e9;
    transition: 0.25s ease-in-out;
    user-select: none;
}

/* Hide radio */
.trip-type-btn input {
    display: none;
}

/* FULL DAY – Green */
.trip-type-btn.full {
    border-color: #28a745;
}
.trip-type-btn.full input:checked + span,
.trip-type-btn.full input:checked {
    background: #28a745;
    color: #fff;
    border-radius: 8px;
    padding: 10px 20px;
}

/* HALF DAY – Yellow */
.trip-type-btn.half {
    border-color: #ffc107;
}
.trip-type-btn.half input:checked + span,
.trip-type-btn.half input:checked {
    background: #ffc107;
    color: #000;
    border-radius: 8px;
    padding: 10px 20px;
}

/* Hover effect */
.trip-type-btn:hover {
    background: #f1f1f1;
}

.trips-page {
    background: #f4f7fb;
    min-height: calc(100vh - 57px);
}

.trips-hero {
    background: linear-gradient(135deg, #123c69 0%, #1d6fa5 50%, #1b8a5a 100%);
    border-radius: 8px;
    color: #fff;
    padding: 22px 24px;
    box-shadow: 0 14px 34px rgba(18, 60, 105, 0.22);
}

.trips-hero .breadcrumb a,
.trips-hero .breadcrumb-item,
.trips-hero .breadcrumb-item.active {
    color: rgba(255, 255, 255, 0.86);
}

.trips-hero .breadcrumb-item + .breadcrumb-item::before {
    color: rgba(255, 255, 255, 0.62);
}

.trip-panel {
    border: 1px solid #e5edf5;
    border-radius: 8px;
    box-shadow: 0 12px 28px rgba(15, 23, 42, 0.08);
}

.filter-panel {
    background: #fff;
    border: 1px solid #e6edf5;
    border-radius: 8px;
    padding: 16px;
}

.filter-panel .form-label {
    color: #40556c;
    font-size: 12px;
    margin-bottom: 6px;
}

.filter-panel .form-control,
.filter-panel .form-select {
    border-color: #d8e2ec;
    border-radius: 7px;
}

.trip-table {
    border-color: #e7edf4;
    color: #26384c;
}

.trip-table thead th {
    background: #eef6ff;
    color: #17395c;
    border-color: #dce8f5;
    font-size: 12px;
    letter-spacing: 0;
    text-transform: uppercase;
    vertical-align: middle;
}

.trip-table tbody td {
    border-color: #edf2f7;
    vertical-align: middle;
}

.trip-table tbody tr:hover {
    background: #f8fbff;
}

.trip-place-column {
    width: 220px;
    max-width: 220px;
}

.trip-place-text {
    display: block;
    width: 220px;
    max-width: 220px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    cursor: help;
}

.agent-pill {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: #15283d;
    font-weight: 700;
}

.agent-pill::before {
    content: "";
    width: 30px;
    height: 30px;
    border-radius: 50%;
    background: #e7f1ff;
    border: 1px solid #c9ddf4;
}

.trip-soft-badge {
    background: #edf7ff;
    border: 1px solid #cfe8fb;
    color: #15567d;
    border-radius: 999px;
    display: inline-flex;
    font-weight: 700;
    padding: 6px 10px;
}

.action-stack {
    display: inline-flex;
    flex-direction: column;
    align-items: stretch;
    gap: 8px;
    min-width: 112px;
}

.empty-trips {
    background: #f8fafc;
    border-radius: 8px;
}
</style>
@section('content')
<main class="app-main trips-page">
    <div class="app-content-header">
        <div class="container-fluid">
            <div class="trips-hero">
            <div class="row align-items-center">
                <div class="col-sm-6">
                    <h3 class="mb-1 fw-bold"><i class="fas fa-route me-2"></i>Trips</h3>
                    <div class="small opacity-75">Trip approvals, route logs, odometer readings and map tracking</div>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-end mb-0">
                        <li class="breadcrumb-item"><a href="#" class="text-decoration-none">Trip Management</a></li>
                        <li class="breadcrumb-item active">All Trips</li>
                    </ol>
                </div>
            </div>
            </div>
        </div>
    </div>

    {{-- Main Content --}}
    <div class="app-content">
        <div class="container-fluid">
            @if (session('error'))
                <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
            @endif

            <div class="card trip-panel">
                <div class="card-body">
                    {{-- 🔹 Filter Section --}}
                    <form method="GET" action="{{ route('trips.index') }}" class="filter-panel mb-4">
                        <div class="row g-3 align-items-end">
                            <div class="col-md-2">
                                <label class="form-label fw-semibold">From Date</label>
                                <input type="date" name="from_date" value="{{ $from_date }}" class="form-control form-control-sm">
                            </div>

                            <div class="col-md-2">
                                <label class="form-label fw-semibold">To Date</label>
                                <input type="date" name="to_date" value="{{ $to_date }}" class="form-control form-control-sm">
                            </div>

                            <div class="col-md-2">
                                <label class="form-label fw-semibold">State</label>
                                <select id="stateSelect" name="state" class="form-select form-select-sm">
                                    <option value="">All</option>
                                    @foreach($states as $state)
                                        <option value="{{ $state->id }}" {{ request('state') == $state->id ? 'selected' : '' }}>
                                            {{ $state->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-2">
                                <label class="form-label fw-semibold">Employee Name</label>
                                <select id="employeeSelect" name="employee" class="form-select form-select-sm">
                                    <option value="">All</option>
                                    @foreach($employees as $emp)
                                        <option value="{{ $emp->id }}" {{ request('employee') == $emp->id ? 'selected' : '' }}>
                                            {{ $emp->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-2">
                                <label class="form-label fw-semibold">Approval Status</label>
                                <select name="approval_status" class="form-select form-select-sm">
                                    <option value="">All</option>
                                    <option value="approved" {{ request('approval_status') == 'approved' ? 'selected' : '' }}>Approved</option>
                                    <option value="pending" {{ request('approval_status') == 'pending' ? 'selected' : '' }}>Pending</option>
                                    <option value="denied" {{ request('approval_status') == 'denied' ? 'selected' : '' }}>Denied</option>
                                </select>
                            </div>

                            
                            <div class="col-md-1">
                                <button type="submit" class="btn btn-primary w-100 shadow-sm" title="Search">
                                    <i class="fas fa-search me-1"></i>
                                </button>
                            </div>
                            <div class="col-md-1">
                                <a href="{{ route('trips.index') }}" class="btn btn-light border w-100 shadow-sm" title="Reset">
                                    <i class="fas fa-undo me-1"></i>
                                </a>
                            </div>
                        </div>
                    </form>
                    {{-- 🔹 End Filter Section --}}
                    
                    @can('view_all_trip')
                    
                        <div class="table-responsive">
                            <table id="trips-table" class="table table-hover align-middle table-bordered text-nowrap trip-table">
                                <thead class="text-center">
                                    <tr>
                                        <th>#</th>
                                        <th>Agent</th>
                                        <th>Day Start / End</th>
                                        <th>Vehicle & Type</th>
                                        <th class="trip-place-column">Places</th>
                                        <th>Customers</th>
                                        <th>KM Images</th>
                                        <th>KM Info</th>
                                        <th>Map Tracking</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($trips as $trip)
                                        <tr>
                                            <td class="text-center fw-semibold text-secondary">{{ $loop->iteration }}</td>

                                            <td>
                                                <span class="agent-pill">{{ $trip->user->name ?? 'N/A' }}</span><br>
                                            </td>
                                            <td>
                                                 <div>
                                                    <strong>Start:</strong>
                                                    @php $startTime = $trip->start_time; @endphp
                                                    <span class="text-success">
                                                        {{ $trip->trip_date ? \Carbon\Carbon::parse($trip->trip_date)->format('d-m-y') : '-' }}
                                                        {{ $startTime ? \Carbon\Carbon::parse($startTime)->format('H:i a') : '-' }}
                                                    </span>
                                                </div>
                                                <div>
                                                    <strong>End:</strong>
                                                    @if ($trip->status === 'completed')
                                                        @php $endTime = $trip->end_time; @endphp
                                                        <span class="text-danger">
                                                            {{ $trip->trip_date ? \Carbon\Carbon::parse($trip->trip_date)->format('d-m-y') : '-' }}
                                                            {{ $endTime ? \Carbon\Carbon::parse($endTime)->format('H:i a') : '-' }}
                                                        </span>
                                                    @else
                                                        <span class="badge bg-warning text-dark">Running</span>
                                                    @endif
                                                </div>
                                            </td>

                                            <td>
                                                <span class="trip-soft-badge">
                                                    {{ $trip->travelMode->name ?? '-' }}
                                                </span><br><br>
                                                <span class="trip-soft-badge">
                                                    {{ $trip->tourType->name ?? "-" }}
                                                </span>
                                            </td>

                                            <td class="trip-place-column">
                                                <span class="trip-place-text" title="{{ $trip->place_to_visit ?? '-' }}">
                                                    {{ $trip->place_to_visit ?? '-' }}
                                                </span>
                                            </td>

                                            <td>
                                                @forelse ($trip->customers as $customer)
                                                    <span class="badge bg-light text-dark border mb-1">
                                                        <i class="fas fa-user me-1"></i>{{ $customer->agro_name ?? '-'}}
                                                    </span><br>
                                                @empty
                                                    <span class="text-muted">-</span>
                                                @endforelse
                                            </td>

                                            
                                            <td class="text-center">
                                                @if ($trip->start_km_photo || $trip->end_km_photo)
                                                    <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#kmImagesModal{{ $trip->id }}">
                                                        <i class="fas fa-image me-1"></i> View
                                                    </button>
                                                @else
                                                    <span class="text-muted">No Images</span>
                                                @endif
                                            </td>

                                            <td>
                                                <div><strong>Start:</strong> {{ $trip->starting_km ?? '-' }}</div>
                                                <div><strong>End:</strong> {{ $trip->end_km ?? '-' }}</div>
                                                <div><strong>Diff:</strong>
                                                    @if (!is_null($trip->starting_km) && !is_null($trip->end_km))
                                                        <span class="fw-semibold text-primary">
                                                            {{ (float) $trip->end_km - (float) $trip->starting_km }}
                                                        </span>
                                                    @else
                                                        -
                                                    @endif
                                                </div>
                                                <div><strong>GPS (km):</strong> {{ $trip->total_distance_km }}</div>
                                            </td>

                                            <td class="text-center">
                                                <div class="action-stack">

                                                    {{-- View Map --}}
                                                    <a href="{{ route('trips.show', $trip) }}"
                                                    target="_blank"
                                                    class="btn btn-outline-primary btn-sm">
                                                        <i class="fas fa-map-marked-alt me-1"></i> Map
                                                    </a>

                                                    {{-- Logs count --}}
                                                    <span class="badge bg-info text-dark px-2 py-1"
                                                        style="font-size: 11px;">
                                                        {{ $trip->tripLogs->count() ?? 0 }} logs
                                                    </span>

                                                    {{-- View Logs --}}
                                                    <button
                                                        type="button"
                                                        class="btn btn-primary btn-sm px-2 py-1 view-logs-btn"
                                                        style="font-size: 11px;"
                                                        data-trip-id="{{ $trip->id }}"
                                                        data-url="{{ route('trips.logs', $trip->id) }}"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#logsModal">
                                                         <i class="fas fa-list me-1"></i> Logs
                                                    </button>

                                                </div>
                                            </td>

                                            <td class="text-center">
                                                @if($trip->approval_status == "pending")
                                                <button class="btn btn-outline-secondary btn-sm mb-2"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#editKmModal{{ $trip->id }}">
                                                    <i class="fas fa-edit me-1"></i> Edit KM
                                                </button>
                                                @endif
                                                {{-- @if (auth()->user()->can('approvals_all_trip') && $trip->approval_status === 'pending') --}}
                                                @if ($trip->approval_status === 'pending')
                                                    <div class="dropdown">
                                                        <button class="btn btn-warning btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                                            Pending
                                                        </button>
                                                        <ul class="dropdown-menu shadow-sm">
                                                             <li>
                                                                <a href="#" class="dropdown-item text-success" data-bs-toggle="modal"
                                                                data-bs-target="#approveModal{{ $trip->id }}">
                                                                    <i class="fas fa-check me-1"></i> Approve
                                                                </a>
                                                            </li>
                                                            <li>
                                                                <a href="#" class="dropdown-item text-danger" data-bs-toggle="modal"
                                                                   data-bs-target="#denyModal{{ $trip->id }}">
                                                                   <i class="fas fa-times me-1"></i> Deny
                                                                </a>
                                                            </li>
                                                        </ul>
                                                    </div>
                                                @else
                                                    <span class="badge 
                                                        @if($trip->approval_status == 'approved') bg-success 
                                                        @elseif($trip->approval_status == 'denied') bg-danger 
                                                        @else bg-secondary @endif">
                                                        {{ ucfirst($trip->approval_status) }}
                                                    </span>
                                                    @if ($trip->approval_status === 'denied' && $trip->approval_reason)
                                                        <br><small class="text-muted">Reason: {{ $trip->approval_reason }}</small>
                                                    @endif
                                                    @if ($trip->approval_status === 'denied' && $trip->approvedByUser)
                                                        <br><small class="text-muted">By: {{ $trip->approvedByUser->name }}</small>
                                                    @endif
                                                @endif

                                                {{-- @can('delete_all_trip') --}}
                                                @if ($trip->approval_status === 'pending')
                                                <form action="{{ route('trips.destroy', $trip) }}" method="POST" class="d-inline">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="btn btn-link p-0 text-danger" onclick="return confirm('Are you sure?')">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </form>
                                                @endif
                                                {{-- @endcan --}}
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="10" class="text-center text-muted py-5">
                                                <div class="empty-trips p-4">
                                                    <i class="fas fa-route fa-2x mb-2 text-secondary"></i>
                                                    <div class="fw-semibold">No trips found.</div>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    @endcan
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="logsModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="logsModalTitle">Trip Logs</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">

                    <!-- Loader -->
                    <div id="logsLoader" class="text-center py-4 d-none">
                        <div class="spinner-border text-primary"></div>
                    </div>

                    <!-- No logs -->
                    <p id="noLogsText" class="text-center text-muted d-none">
                        No logs available
                    </p>

                    <!-- Table -->
                    <div id="logsTableWrapper" class="table-responsive d-none">
                        <table class="table table-bordered table-striped table-sm align-middle text-nowrap">
                            <thead class="table-light">
                                <tr>
                                    <th>#</th>
                                    <th>Latitude</th>
                                    <th>Longitude</th>
                                    <th>Battery</th>
                                    <th>GPS</th>
                                    <th>Mobile Status</th>
                                    <th>Recorded At</th>
                                    <th>Created At</th>
                                    <th>Updated At</th>
                                </tr>
                            </thead>
                            <tbody id="logsTableBody"></tbody>
                        </table>
                    </div>

                </div>
            </div>
        </div>
    </div>

    {{-- Logs Modals --}}
    @foreach ($trips as $trip)
        @if ($trip->approval_status === 'pending')
                <div class="modal fade" id="denyModal{{ $trip->id }}" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog">
                        <form method="POST" action="{{ route('trips.approve', $trip->id) }}" class="modal-content border-0 shadow">
                            @csrf
                            <input type="hidden" name="status" value="denied">
                            <div class="modal-header bg-danger text-white">
                                <h5 class="modal-title">Deny Trip #{{ $trip->id }}</h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <p><strong>Date:</strong> {{ $trip->trip_date }}</p>
                                <p><strong>Distance:</strong> {{ $trip->total_distance_km }} km</p>
                                <p><strong>Created by:</strong> {{ $trip->user->name ?? 'N/A' }}</p>
                                <p><strong>Company:</strong> {{ $trip->company->name ?? 'N/A' }}</p>
                                <div class="mb-3">
                                    <label for="reason-{{ $trip->id }}" class="form-label">Reason for Denial</label>
                                    <textarea name="reason" id="reason-{{ $trip->id }}" class="form-control" rows="3" required></textarea>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="submit" class="btn btn-danger">Submit Denial</button>
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            </div>
                        </form>
                    </div>
                </div>
        @endif

        <div class="modal fade" id="editKmModal{{ $trip->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form method="POST" action="{{ route('trips.updateKm', $trip->id) }}" class="modal-content border-0 shadow">
                    @csrf
                    @method('PUT')
                    <div class="modal-header bg-secondary text-white">
                        <h5 class="modal-title">Edit KM for Trip #{{ $trip->id }}</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Starting KM</label>
                            <input type="number" name="starting_km"
                                class="form-control"
                                min="0"
                                oninput="if(this.value < 0) this.value = '';"
                                value="{{ $trip->starting_km ?? '' }}" required
                                >
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Ending KM</label>
                            <input type="number" name="end_km"
                                class="form-control"
                                value="{{ $trip->end_km ?? '' }}"
                                placeholder="Enter end KM"
                                min="0"
                                oninput="if(this.value < 0) this.value = '';"
                                required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Diff</label>
                            <input type="number" name="diff"
                                class="form-control"
                                value="{{ (float) $trip->end_km - (float) $trip->starting_km }}"
                                placeholder="Enter end KM"
                                min="0"
                                oninput="if(this.value < 0) this.value = '';"
                                readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">gps</label>
                            <input type="number" name="gps"
                                class="form-control"
                                value="{{ $trip->total_distance_km ?? '' }}"
                                placeholder="Enter end KM"
                                min="0"
                                oninput="if(this.value < 0) this.value = '';"
                                readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Tour Type</label>
                            <select name="tour_type" class="form-select" required>
                                <option value="">Select Tour Type</option>
                                @foreach($TourType as $type)
                                    <option value="{{ $type->id }}"
                                        {{ $trip->tour_type == $type->id ? 'selected' : '' }}>
                                        {{ $type->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Travel Mode</label>
                            <select name="travel_mode" class="form-select" required>
                                <option value="">Select Travel Mode</option>
                                @foreach($TravelMode as $mode)
                                    <option value="{{ $mode->id }}"
                                        {{ $trip->travel_mode == $mode->id ? 'selected' : '' }}>
                                        {{ $mode->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-secondary">
                            <i class="fas fa-save me-1"></i> Save Changes
                        </button>
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                            Cancel
                        </button>
                    </div>
                </form>
            </div>
        </div>
        
        <div class="modal fade" id="approveModal{{ $trip->id }}" tabindex="-1" aria-labelledby="approveModalLabel{{ $trip->id }}" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    
                    <form id="approveForm{{ $trip->id }}" method="POST" action="{{ route('trips.approve', $trip->id) }}">
                        @csrf
                        <input type="hidden" name="status" value="approved">

                        <div class="modal-header bg-success text-white">
                            <h5 class="modal-title" id="approveModalLabel{{ $trip->id }}">Approve Trip</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>

                        <div class="modal-body">
                            @php
                                $travelled_km = max(0, (float)$trip->end_km - (float)$trip->starting_km);
                                $userSlabType = $trip->user->slab ?? 'Slab Wise';
                                $slabInfo = null;
                                
                                if ($userSlabType == 'Individual') {
                                    $slabInfo = \App\Models\TaDaSlab::where('user_id', $trip->user->id)->first();
                                } else {
                                    $slabInfo = \App\Models\TaDaSlab::whereNull('user_id')->first();
                                }
                                
                                $limitEnabled = $slabInfo ? $slabInfo->travel_mode_enabled : 0;
                                $limitValue = $slabInfo ? $slabInfo->travel_mode_limit : 0;
                                $showOverride = ($limitEnabled == 1 && $travelled_km < $limitValue);
                            @endphp

                            @if($showOverride)
                                <div class="alert alert-warning py-2 px-3 mb-3">
                                    <label class="form-label fw-semibold mb-1">
                                        Trip KM ({{ $travelled_km }}) is below allowed limit ({{ $limitValue }}). Do you still want to approve?
                                    </label>
                                    <select name="trip_limit_override_confirm" class="form-select form-select-sm" required>
                                        <option value="">-- Select --</option>
                                        <option value="3">TA Only</option>
                                        <option value="2">DA Only</option>
                                        <option value="1">Both (Eligible for TA-DA)</option>
                                        <option value="0">No (Not Eligible for TA-DA)</option>
                                    </select>
                                </div>
                            @endif

                            <p class="fw-semibold mb-2">Select Trip Type:</p>

                            <div class="trip-type-group">

                                <label class="trip-type-btn full">
                                    <input type="radio" name="trip_type" value="full" data-form="approveForm{{ $trip->id }}">
                                    <span>Full Day</span>
                                </label>

                                <label class="trip-type-btn half">
                                    <input type="radio" name="trip_type" value="half" data-form="approveForm{{ $trip->id }}">
                                    <span>Half Day</span>
                                </label>

                            </div>
                        </div>

                    </form>

                </div>
            </div>
        </div>

        <div class="modal fade" id="kmImagesModal{{ $trip->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow">
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title mb-0">Trip #{{ $trip->id }} - KM Images</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body text-center">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <h6 class="fw-semibold text-success">Opening</h6>
                                @if ($trip->start_km_photo)
                                    <a href="{{ asset('storage/' . $trip->start_km_photo) }}" target="_blank">
                                        <img src="{{ asset('storage/' . $trip->start_km_photo) }}" class="img-fluid rounded shadow-sm border" alt="Opening KM">
                                    </a>
                                @else
                                    <p class="text-muted mb-0">No Image</p>
                                @endif
                            </div>
                            <div class="col-md-6">
                                <h6 class="fw-semibold text-danger">Closing</h6>
                                @if ($trip->end_km_photo)
                                    <a href="{{ asset('storage/' . $trip->end_km_photo) }}" target="_blank">
                                        <img src="{{ asset('storage/' . $trip->end_km_photo) }}" class="img-fluid rounded shadow-sm border" alt="Closing KM">
                                    </a>
                                @else
                                    <p class="text-muted mb-0">No Image</p>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            Close
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endforeach

</main>
@endsection
@push('scripts')
<script>
$(document).on('click', '.view-logs-btn', function () {
    let tripId = $(this).data('trip-id');
    let url    = $(this).data('url');

    $('#logsModalTitle').text('Trip Logs #' + tripId);
    $('#logsTableBody').html('');
    $('#logsLoader').removeClass('d-none');
    $('#logsTableWrapper').addClass('d-none');
    $('#noLogsText').addClass('d-none');

    $.ajax({
        url: url,
        type: "GET",
        success: function (res) {

            $('#logsLoader').addClass('d-none');

            let logs = res.logs ?? [];

            if (logs.length === 0) {
                $('#noLogsText').removeClass('d-none');
                return;
            }

            $('#logsTableWrapper').removeClass('d-none');

            $.each(logs, function (index, log) {
                $('#logsTableBody').append(`
                    <tr>
                        <td>${index + 1}</td>
                        <td>${log.latitude}</td>
                        <td>${log.longitude}</td>
                        <td>${log.battery}</td>
                        <td>
                            ${log.gps_status == 1
                                ? '<span class="badge bg-success">On</span>'
                                : '<span class="badge bg-danger">Off</span>'}
                        </td>
                        <td>
                            ${log.mobile_status == 1
                                ? '<span class="badge bg-success">On</span>'
                                : '<span class="badge bg-danger">-</span>'}
                        </td>
                        <td>${log.recorded_at}</td>
                        <td>${log.created_at ?? '-'}</td>
                        <td>${log.updated_at ?? '-'}</td>
                    </tr>
                `);
            });
        },
        error: function () {
            $('#logsLoader').addClass('d-none');
            alert('Failed to load trip logs');
        }
    });
});

document.addEventListener("DOMContentLoaded", function () {
    document.querySelectorAll(".trip-type-btn input").forEach(input => {
        input.addEventListener("change", function () {
            const formId = this.getAttribute("data-form");
            document.getElementById(formId).submit();
        });
    });
});

$(document).ready(function () {
    var tripsCount = @json($trips->count());
    if (tripsCount > 0) {
        $('#trips-table').DataTable({
            responsive: true,
            autoWidth: false,
            pageLength: 10,
            lengthMenu: [5, 10, 25, 50],
            columnDefs: [
                { orderable: false, targets: -1 } 
            ]
        });
    }
});

$('#stateSelect').on('change', function () {
    let stateId = $(this).val();

    $.ajax({
        url: "{{ route('admin.getEmployeesByState') }}",
        type: "GET",
        data: { state_id: stateId },
        success: function (res) {
            let employeeSelect = $('#employeeSelect');
            employeeSelect.empty();
            employeeSelect.append('<option value="">All</option>');

            $.each(res, function (key, emp) {
                employeeSelect.append(
                    `<option value="${emp.id}">${emp.name}</option>`
                );
            });
        }
    });
});
</script>

@endpush
