@extends('admin.layout.layout')
@section('title', 'Party Outstanding | Trackag')

@section('content')
@php
    $amountFormatter = new \NumberFormatter('en_IN', \NumberFormatter::DECIMAL);
    $amountFormatter->setAttribute(\NumberFormatter::FRACTION_DIGITS, 2);
@endphp
<main class="app-main">
    <div class="app-content-header py-3 bg-light border-bottom">
        <div class="container-fluid px-4">
            <div class="row align-items-center">
                <div class="col-sm-6">
                    <h3 class="mb-0 text-primary"><i class="bi bi-wallet2 me-2"></i>Party Outstanding</h3>
                </div>
                <div class="col-sm-6 text-sm-end">
                    <ol class="breadcrumb float-sm-end mb-0">
                        <li class="breadcrumb-item"><a href="{{ url('admin/dashboard') }}">Dashboard</a></li>
                        <li class="breadcrumb-item active">Party Outstanding</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="app-content py-4">
        <div class="container-fluid px-4">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white border-0 py-3">
                    <h5 class="mb-0 text-primary fw-semibold">Party Outstanding Details</h5>
                </div>
                <div class="card-body table-responsive">
                    <div class="row mb-3 align-items-end">
                        <div class="col-md-2">
                            <label for="min-date" class="form-label">From Date</label>
                            <input type="date" id="min-date" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-2">
                            <label for="max-date" class="form-label">To Date</label>
                            <input type="date" id="max-date" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-3">
                            <button type="button" id="btn-bulk-delete" class="btn btn-danger btn-sm" style="display: none;">
                                <i class="bi bi-trash me-1"></i>Delete Selected
                            </button>
                        </div>
                    </div>
                    <table id="data-table" class="table table-bordered table-hover table-striped align-middle">
                        <thead class="table-light text-uppercase" style="font-size: 13px;">
                            <tr>
                                <th class="text-center"><input type="checkbox" id="select-all" aria-label="Select all filtered records"></th>
                                <th>Sr. No.</th>
                                <th>Financial Year</th>
                                <th>Invoice Date</th>
                                <th>Invoice No</th>
                                <th>Party Name</th>
                                <th>Bill Type</th>
                                <th class="text-end">Bill Amt</th>
                                <th class="text-end">Credit Amt</th>
                                <th class="text-end">Pending Amt</th>
                                <th>Due on</th>
                                <th>Over Due by</th>
                                <th>Updated At</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($records as $index => $record)
                            <tr>
                                <td class="text-center"><input type="checkbox" class="row-checkbox" value="{{ $record->id }}" aria-label="Select invoice {{ $record->invoice_no }}"></td>
                                <td>{{ $record->sr_no ?? $loop->iteration }}</td>
                                <td>{{ $record->financial_year }}</td>
                                <td data-order="{{ $record->invoice_date?->format('Y-m-d') }}">{{ $record->invoice_date?->format('d-m-Y') }}</td>
                                <td>{{ $record->invoice_no }}</td>
                                <td>{{ $record->party_name }}</td>
                                <td>{{ $record->bill_type }}</td>
                                <td class="text-end" data-order="{{ $record->bill_amount }}">{{ $amountFormatter->format($record->bill_amount) }}</td>
                                <td class="text-end" data-order="{{ $record->credit_amount }}">{{ $amountFormatter->format($record->credit_amount) }}</td>
                                <td class="text-end" data-order="{{ $record->pending_amount }}">{{ $amountFormatter->format($record->pending_amount) }}</td>
                                <td data-order="{{ $record->due_on?->format('Y-m-d') }}">{{ $record->due_on?->format('d-m-Y') ?? '—' }}</td>
                                <td data-order="{{ $record->overdue_by }}">{{ $record->overdue_by === null ? '—' : $record->overdue_by . ' days' }}</td>
                                <td class="text-nowrap" data-order="{{ $record->updated_at?->timestamp }}">{{ $record->updated_at?->format('d-m-Y H:i:s') ?? '—' }}</td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="13" class="text-center text-muted py-4">No data available</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                    
                </div>
            </div>
        </div>
    </div>
</main>
@endsection

@push('scripts')
@if($records->isNotEmpty())
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
@endif
<script>
$(document).ready(function() {
    var recordsCount = @json($records->count());
    if (recordsCount > 0) {
        
        $.fn.dataTable.ext.search.push(
            function( settings, data, dataIndex ) {
                if (settings.nTable.id !== 'data-table') { return true; }

                var minDateStr = $('#min-date').val();
                var maxDateStr = $('#max-date').val();
                if (!minDateStr && !maxDateStr) { return true; }

                // Invoice Date is column 3, following the selection column.
                // Compare ISO calendar dates without browser timezone conversion.
                var parts = (data[3] || '').trim().match(/^(\d{2})-(\d{2})-(\d{4})$/);
                if (!parts) { return false; }
                var rowDate = parts[3] + '-' + parts[2] + '-' + parts[1];

                if (minDateStr && rowDate < minDateStr) { return false; }
                if (maxDateStr && rowDate > maxDateStr) { return false; }
                return true;
            }
        );

        var table = $('#data-table').DataTable({
            responsive: true,
            autoWidth: false,
            pageLength: 50,
            lengthMenu: [15, 25, 50, 100],
            dom: '<"row align-items-center mb-3"<"col-sm-12 col-md-4"l><"col-sm-12 col-md-4 text-center"B><"col-sm-12 col-md-4 text-end"f>>rt<"row"<"col-sm-12 col-md-6"i><"col-sm-12 col-md-6"p>>',
            buttons: [
                {
                    extend: 'csvHtml5',
                    text: '<i class="fas fa-file-csv"></i> Export CSV',
                    className: 'btn btn-success btn-sm mb-2',
                    exportOptions: { columns: ':not(:first-child)' }
                },
                {
                    extend: 'pdfHtml5',
                    text: '<i class="fas fa-file-pdf"></i> Export PDF',
                    className: 'btn btn-danger btn-sm mb-2',
                    title: 'Party Outstanding',
                    orientation: 'landscape',
                    pageSize: 'A3',
                    exportOptions: { columns: ':not(:first-child)', modifier: { search: 'applied', page: 'all' } },
                    customize: function (doc) {
                        doc.defaultStyle.fontSize = 9;
                        doc.styles.tableHeader.fontSize = 10;
                        const table = doc.content.find(item => item.table).table;
                        table.headerRows = 1;
                        table.widths = [38, 66, 66, 94, '*', 66, 94, 94, 94, 66, 58, 104];
                        table.body.forEach(row => {
                            // Amount columns after excluding the selection checkbox.
                            [6, 7, 8].forEach(index => { row[index].alignment = 'right'; });
                        });
                    }
                }
            ],
            order: [],
            columnDefs: [{ targets: 0, orderable: false, searchable: false }],
        });

        $('#min-date, #max-date').on('change', function () {
            table.draw();
        });

        function updateSelection() {
            var filtered = $('input.row-checkbox', table.rows({ search: 'applied' }).nodes());
            var checked = filtered.filter(':checked').length;
            $('#select-all').prop('checked', filtered.length > 0 && checked === filtered.length)
                .prop('indeterminate', checked > 0 && checked < filtered.length);
            $('#btn-bulk-delete').toggle(table.$('input.row-checkbox:checked').length > 0);
        }

        $('#select-all').on('change', function () {
            $('input.row-checkbox', table.rows({ search: 'applied' }).nodes()).prop('checked', this.checked);
            updateSelection();
        });
        $('#data-table tbody').on('change', '.row-checkbox', updateSelection);
        table.on('draw', updateSelection);

        $('#btn-bulk-delete').on('click', function () {
            var ids = table.$('input.row-checkbox:checked').map(function () { return this.value; }).get();
            if (!ids.length) { return; }

            Swal.fire({
                title: 'Delete selected records?',
                text: ids.length + ' selected outstanding record(s) will be permanently deleted.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                confirmButtonText: 'Yes, delete'
            }).then(function (result) {
                if (!result.isConfirmed) { return; }
                $('#btn-bulk-delete').prop('disabled', true);
                $.ajax({
                    url: @json(route('party.outstanding.bulk-delete')),
                    type: 'POST',
                    headers: { Accept: 'application/json' },
                    data: { _token: @json(csrf_token()), ids: ids },
                    success: function (response) {
                        if (response.success) {
                            Swal.fire('Deleted', response.deleted + ' record(s) deleted.', 'success').then(function () { location.reload(); });
                        } else {
                            Swal.fire('Error', 'Failed to delete records.', 'error');
                        }
                    },
                    error: function () { Swal.fire('Error', 'Could not delete records. Please try again.', 'error'); },
                    complete: function () { $('#btn-bulk-delete').prop('disabled', false); }
                });
            });
        });

    }
});
</script>
@endpush
