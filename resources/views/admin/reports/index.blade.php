@extends('admin.layout.layout')

@push('styles')
<style>
    .reports-page { background-color: #f8fafc; min-height: calc(100vh - 57px); }
    .filter-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 1rem; padding: 1.5rem; margin-bottom: 1.5rem; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05); }
    .btn-view { background: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe; font-weight: 600; font-size: 0.75rem; padding: 0.25rem 0.5rem; border-radius: 0.4rem; transition: all 0.2s; }
    .btn-view:hover { background: #dbeafe; color: #1d4ed8; }
</style>
@endpush

@section('content')
<main class="app-main reports-page">
    <div class="content py-4">
        <div class="container-fluid">
            
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h5 class="section-title mb-0">
                    <i class="fas fa-file-alt text-primary me-2"></i> Employee Activity Reports
                </h5>
            </div>

            <!-- Filter Section -->
            <div class="filter-card">
                <form method="GET" action="{{ route('reports.index') }}" class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label for="filter" class="form-label fw-bold">Report Type</label>
                        <select name="filter" id="filter" class="form-select">
                            <option value="daily" {{ $filter == 'daily' ? 'selected' : '' }}>Today</option>
                            <option value="custom" {{ $filter == 'custom' ? 'selected' : '' }}>Custom</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="employee_id" class="form-label fw-bold">Employee</label>
                        <select name="employee_id" id="employee_id" class="form-select">
                            <option value="">All Employees</option>
                            @foreach($employees as $id => $name)
                                <option value="{{ $id }}" @selected($employeeId == $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4 custom-date-fields" style="display: {{ $filter == 'custom' ? 'flex' : 'none' }}; gap: 10px;">
                        <div class="w-50">
                            <label for="start_date" class="form-label fw-bold">Start Date</label>
                            <input type="date" name="start_date" id="start_date" class="form-control" value="{{ request('start_date') }}">
                        </div>
                        <div class="w-50">
                            <label for="end_date" class="form-label fw-bold">End Date</label>
                            <input type="date" name="end_date" id="end_date" class="form-control" value="{{ request('end_date') }}">
                        </div>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="fas fa-filter me-2"></i> Apply Filter
                        </button>
                    </div>
                </form>
            </div>

            <!-- Table Section -->
            <div class="table-responsive">
                <table id="reports-table" class="table table-bordered table-striped align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Location / Tour</th>
                            <th>Employee / Manager</th>
                            <th>Attendance (In / Out / Hrs)</th>
                            <th>Travel KM</th>
                            <th>Parties (Visit / New)</th>
                            <th>Orders</th>
                            <th>Payments</th>
                            <th>Farmer App</th>
                            <th>Field Demo</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($reportData as $data)
                        <tr>
                            <td data-order="{{ $data['sort_date'] }}">{{ $data['date'] }}</td>
                            <td>
                                {{ $data['state'] }}<br>
                                <small class="text-muted">Tour: {{ $data['tour_plan'] }}</small>
                            </td>
                            <td>
                                <span class="fw-bold text-dark">{{ $data['employee_name'] }}</span><br>
                                <small class="text-muted">Mgr: {{ $data['reporting_to'] }}</small>
                            </td>
                            <td>
                                <span class="text-success fw-bold" title="Punch In">{{ $data['punch_in'] }}</span> - 
                                <span class="text-danger fw-bold" title="Punch Out">{{ $data['punch_out'] }}</span><br>
                                <span class="badge bg-light text-dark border mt-1"><i class="fas fa-clock me-1"></i>{{ $data['working_hrs'] }} Hrs</span>
                            </td>
                            <td>
                                {{ $data['travel_km'] }} KM
                                @if(!empty($data['trip_id']))
                                    <br><button class="btn btn-sm btn-view mt-1 py-0 px-2 d-inline-block" onclick="showTripMap({{ $data['trip_id'] }})"><i class="fas fa-map-marked-alt"></i> MAP</button>
                                @endif
                            </td>
                            <td>
                                <div>
                                    <span class="text-muted small">Visit:</span> <span class="fw-bold">{{ $data['visit_party_count'] }}</span>
                                    @if($data['visit_party_count'] > 0)
                                        <button class="btn btn-sm btn-view ms-1 py-0 px-2" onclick="showVisitedParties({{ json_encode($data['visited_parties']) }})">VIEW</button>
                                    @endif
                                </div>
                                <div class="mt-1">
                                    <span class="text-muted small">New:</span> <span class="fw-bold">{{ $data['new_party_count'] }}</span>
                                    @if($data['new_party_count'] > 0)
                                        <button class="btn btn-sm btn-view ms-1 py-0 px-2" onclick="showNewParties({{ json_encode($data['new_parties']) }})">VIEW</button>
                                    @endif
                                </div>
                            </td>
                            <td>
                                <span class="fw-bold">{{ $data['order_count'] }}</span>
                                @if($data['order_count'] > 0)
                                    <br><span class="text-success fw-bold small">(₹{{ number_format($data['order_amount'], 2) }})</span>
                                    <button class="btn btn-sm btn-view mt-1 py-0 px-2 d-block" onclick="showOrders({{ json_encode($data['orders_list']) }})">VIEW</button>
                                @endif
                            </td>
                            <td>
                                <span class="text-success fw-bold">₹{{ number_format($data['payment_collection'], 2) }}</span>
                                @if($data['payment_collection'] > 0)
                                    <br><button class="btn btn-sm btn-view mt-1 py-0 px-2" onclick="showPayments({{ json_encode($data['payments_list']) }})">VIEW</button>
                                @endif
                            </td>
                            <td>{{ $data['farmer_download'] }}</td>
                            <td>
                                <span class="fw-bold">{{ $data['field_demo'] }}</span>
                                @if($data['field_demo'] > 0)
                                    <button class="btn btn-sm btn-view ms-1 py-0 px-2" onclick="showFarmVisits({{ json_encode($data['farm_visits_list']) }})">VIEW</button>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="10" class="text-center py-4 text-muted">No report data found for this filter.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

        </div>
    </div>

    @include('admin.reports.partials.visited-parties-modal')
    @include('admin.reports.partials.new-parties-modal')
    @include('admin.reports.partials.orders-modal')
    @include('admin.reports.partials.payments-modal')
    @include('admin.reports.partials.farm-visits-modal')

    <!-- Map Modal -->
    <div class="modal fade" id="tripMapModal" tabindex="-1" aria-labelledby="tripMapModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header border-0 bg-light">
                    <h5 class="modal-title fw-bold" id="tripMapModalLabel"><i class="fas fa-map-marked-alt text-primary me-2"></i>Trip Route Map</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0" style="height: 600px;">
                    <iframe id="tripMapIframe" src="" width="100%" height="100%" frameborder="0" style="border:0;" allowfullscreen="" aria-hidden="false" tabindex="0"></iframe>
                </div>
            </div>
        </div>
    </div>
</main>
@endsection

@push('scripts')
@if($reportData->isNotEmpty())
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
@endif
<script>
    document.getElementById('filter').addEventListener('change', function() {
        if(this.value === 'custom') {
            document.querySelector('.custom-date-fields').style.display = 'flex';
        } else {
            document.querySelector('.custom-date-fields').style.display = 'none';
        }
    });

    function getPartyName(customer, defaultId) {
        if (customer) {
            return customer.agro_name || customer.name || customer.contact_person_name || 'Unnamed Party';
        }
        return 'Party ID: ' + (defaultId || 'Unknown');
    }

    function showTripMap(tripId) {
        var mapIframe = document.getElementById('tripMapIframe');
        var url = '/admin/trips/' + tripId + '/map';
        mapIframe.src = url;
        
        var modalElement = document.getElementById('tripMapModal');
        if (typeof bootstrap !== 'undefined') {
            var modal = new bootstrap.Modal(modalElement);
            modal.show();
        } else {
            $(modalElement).modal('show');
        }
    }

    function showVisitedParties(parties) {
        let content = '';
        if(parties.length === 0) {
            content = '<p class="text-center text-muted">No parties visited.</p>';
        } else {
            content = '<ul class="list-group list-group-flush">';
            parties.forEach(party => {
                let partyName = getPartyName(party.customer, party.customer_id);
                let checkIn = 'N/A';
                if (party.check_in_time) {
                    let date = new Date(party.check_in_time);
                    checkIn = date.toLocaleString('en-IN', {
                        day: '2-digit', month: 'short', year: 'numeric',
                        hour: '2-digit', minute: '2-digit', hour12: true
                    });
                }
                
                content += `<li class="list-group-item d-flex justify-content-between align-items-center">
                                <span><i class="fas fa-building me-2 text-primary"></i> ${partyName}</span>
                                <span class="badge bg-light text-dark">Checked In: ${checkIn}</span>
                            </li>`;
            });
            content += '</ul>';
        }
        
        document.getElementById('visitedPartiesContent').innerHTML = content;
        
        var modalElement = document.getElementById('visitedPartiesModal');
        if (typeof bootstrap !== 'undefined') {
            var modal = new bootstrap.Modal(modalElement);
            modal.show();
        } else {
            $(modalElement).modal('show');
        }
    }
    function showNewParties(parties) {
        let content = '';
        if(parties.length === 0) {
            content = '<p class="text-center text-muted">No new parties.</p>';
        } else {
            content = '<ul class="list-group list-group-flush">';
            parties.forEach(party => {
                let partyName = party.agro_name || party.name || party.contact_person_name || 'Unnamed Party';
                let checkIn = 'N/A';
                if (party.created_at) {
                    let date = new Date(party.created_at);
                    checkIn = date.toLocaleString('en-IN', {
                        day: '2-digit', month: 'short', year: 'numeric',
                        hour: '2-digit', minute: '2-digit', hour12: true
                    });
                }
                
                content += `<li class="list-group-item d-flex justify-content-between align-items-center">
                                <span><i class="fas fa-building me-2 text-primary"></i> ${partyName}</span>
                                <span class="badge bg-light text-dark">Added On: ${checkIn}</span>
                            </li>`;
            });
            content += '</ul>';
        }
        
        document.getElementById('newPartiesContent').innerHTML = content;
        
        var modalElement = document.getElementById('newPartiesModal');
        if (typeof bootstrap !== 'undefined') {
            var modal = new bootstrap.Modal(modalElement);
            modal.show();
        } else {
            $(modalElement).modal('show');
        }
    }

    function showOrders(orders) {
        let content = '';
        if(orders.length === 0) {
            content = '<p class="text-center text-muted">No orders found.</p>';
        } else {
            content = '<ul class="list-group list-group-flush">';
            orders.forEach(order => {
                let partyName = getPartyName(order.customer, order.party_id);
                let orderNo = order.order_no || 'N/A';
                let orderDate = 'N/A';
                if (order.created_at) {
                    let date = new Date(order.created_at);
                    orderDate = date.toLocaleString('en-IN', {
                        day: '2-digit', month: 'short', year: 'numeric'
                    });
                }
                
                let amount = 0;
                if(order.items && order.items.length > 0) {
                    amount = order.items.reduce((sum, item) => sum + parseFloat(item.grand_total || 0), 0);
                }
                
                content += `<li class="list-group-item d-flex justify-content-between align-items-start">
                                <div>
                                    <div class="fw-bold"><i class="fas fa-shopping-cart me-2 text-primary"></i> ${partyName}</div>
                                    <small class="text-muted">Order No: ${orderNo} &bull; ${orderDate}</small>
                                </div>
                                <span class="badge bg-success text-white rounded-pill">₹${amount.toFixed(2)}</span>
                            </li>`;
            });
            content += '</ul>';
        }
        
        document.getElementById('ordersContent').innerHTML = content;
        
        var modalElement = document.getElementById('ordersModal');
        if (typeof bootstrap !== 'undefined') {
            var modal = new bootstrap.Modal(modalElement);
            modal.show();
        } else {
            $(modalElement).modal('show');
        }
    }

    function showPayments(payments) {
        let content = '';
        if(payments.length === 0) {
            content = '<p class="text-center text-muted">No payments found.</p>';
        } else {
            content = '<ul class="list-group list-group-flush">';
            payments.forEach(payment => {
                let partyName = getPartyName(payment.customer, payment.customer_id);
                let mode = payment.payment_mode || 'N/A';
                let amount = payment.amount ? parseFloat(payment.amount).toFixed(2) : '0.00';
                let paymentDate = 'N/A';
                if (payment.payment_date) {
                    let date = new Date(payment.payment_date);
                    paymentDate = date.toLocaleString('en-IN', {
                        day: '2-digit', month: 'short', year: 'numeric'
                    });
                }
                
                content += `<li class="list-group-item d-flex justify-content-between align-items-start">
                                <div>
                                    <div class="fw-bold"><i class="fas fa-building me-2 text-success"></i> ${partyName}</div>
                                    <small class="text-muted">Mode: ${mode} &bull; ${paymentDate}</small>
                                </div>
                                <span class="badge bg-success text-white rounded-pill">₹${amount}</span>
                            </li>`;
            });
            content += '</ul>';
        }
        
        document.getElementById('paymentsContent').innerHTML = content;
        
        var modalElement = document.getElementById('paymentsModal');
        if (typeof bootstrap !== 'undefined') {
            var modal = new bootstrap.Modal(modalElement);
            modal.show();
        } else {
            $(modalElement).modal('show');
        }
    }

    function showFarmVisits(visits) {
        let content = '';
        if(visits.length === 0) {
            content = '<p class="text-center text-muted">No field demos found.</p>';
        } else {
            content = '<ul class="list-group list-group-flush">';
            visits.forEach(visit => {
                let f = visit.farmer;
                let farmerName = f ? (f.farmer_name || f.name || 'Unnamed Farmer') : 'Farmer ID: ' + (visit.farmer_id || 'Unknown');
                let cropName = (visit.crop && visit.crop.name) ? visit.crop.name : 'N/A';
                let visitDate = 'N/A';
                if (visit.created_at) {
                    let date = new Date(visit.created_at);
                    visitDate = date.toLocaleString('en-IN', {
                        day: '2-digit', month: 'short', year: 'numeric'
                    });
                }
                
                content += `<li class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="fw-bold"><i class="fas fa-user-tag me-2 text-warning"></i> ${farmerName}</div>
                                    <small class="text-muted">Crop: ${cropName} &bull; ${visitDate}</small>
                                </div>
                            </li>`;
            });
            content += '</ul>';
        }
        
        document.getElementById('farmVisitsContent').innerHTML = content;
        
        var modalElement = document.getElementById('farmVisitsModal');
        if (typeof bootstrap !== 'undefined') {
            var modal = new bootstrap.Modal(modalElement);
            modal.show();
        } else {
            $(modalElement).modal('show');
        }
    }

    $(document).ready(function() {
        var reportsCount = @json(count($reportData));
        if (reportsCount > 0) {
            $('#reports-table').DataTable({
                responsive: true,
                autoWidth: false,
                dom: '<"d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"lBf>rtip',
                buttons: [{
                    extend: 'pdfHtml5',
                    text: 'Export PDF',
                    className: 'btn btn-danger btn-sm',
                    title: 'Employee Activity Report',
                    filename: 'Employee-Activity-Report',
                    messageTop: @js($employees->get($employeeId, 'All Employees')) + ' | ' +
                        @js($filter === 'custom' ? $startDate.' to '.$endDate : ($filter === 'daily' ? today()->format('d M Y') : ucfirst($filter))),
                    orientation: 'landscape',
                    pageSize: 'A4',
                    exportOptions: {
                        modifier: { search: 'applied', page: 'all' },
                        format: {
                            body: function (data, row, column, node) {
                                const cell = node.cloneNode(true);
                                cell.querySelectorAll('button').forEach(button => button.remove());
                                cell.querySelectorAll('br, div + div').forEach(element => element.before('\n'));
                                return cell.textContent.trim().split('\n')
                                    .map(line => line.replace(/\s+/g, ' ').trim()).filter(Boolean).join('\n');
                            }
                        }
                    },
                    customize: function (doc) {
                        doc.pageMargins = [24, 30, 24, 35];
                        doc.defaultStyle.fontSize = 8;
                        doc.styles.tableHeader.fontSize = 9;
                        const table = doc.content.find(item => item.table).table;
                        table.widths = [48, '*', '*', 92, 48, 59, 75, 72, 43, 43];
                        table.headerRows = 1;
                        doc.footer = (page, pages) => ({
                            text: page + ' / ' + pages, alignment: 'center', fontSize: 8
                        });
                    }
                }],
                pageLength: 10,
                lengthMenu: [10, 25, 50, 100]
            });
        }
    });
</script>
@endpush
