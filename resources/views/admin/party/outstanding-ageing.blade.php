@extends('admin.layout.layout')
@section('title', 'Party Outstanding Ageing | Trackag')

@section('content')
<main class="app-main">
    <div class="app-content-header py-3 bg-light border-bottom">
        <div class="container-fluid px-4">
            <h3 class="mb-1 text-primary"><i class="bi bi-hourglass-split me-2"></i>Party Outstanding Ageing</h3>
            <div class="text-muted small">Reports / Outstanding by party and financial year</div>
        </div>
    </div>
    <div class="app-content py-4">
        <div class="container-fluid px-4">
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <div class="row g-3 mb-3 align-items-end">
                        @foreach(['year' => 'Financial Year', 'employee' => 'Employee Name', 'state' => 'State'] as $field => $label)
                            <div class="col-sm-4 col-lg-3">
                                <label class="form-label" for="filter-{{ $field }}">{{ $label }}</label>
                                <select class="form-select ageing-filter" id="filter-{{ $field }}" data-column="{{ ['year'=>1,'employee'=>3,'state'=>4][$field] }}">
                                    <option value="">All</option>
                                    @foreach(collect($rows)->pluck($field)->unique()->sort() as $value)
                                        <option value="{{ $value }}">{{ $value }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endforeach
                        <div class="col-sm-auto"><button id="clear-ageing" class="btn btn-outline-secondary">Reset filters</button></div>
                    </div>
                    <p class="small text-muted">Amounts are grouped by overdue days supplied by Tally. Missing days use the due date, then the invoice date. The first column of amounts by age includes invoices that are not yet due.</p>
                    <div class="table-responsive">
                        <table id="ageing" class="table table-bordered table-hover align-middle text-nowrap w-100">
                            <thead class="table-light">
                                <tr>
                                    <th>Sr. No.</th><th>Financial Year</th><th>Party Name</th><th>Employee Name</th><th>State</th>
                                    <th class="text-end table-primary">Pending Amt</th>
                                    @foreach($buckets as $label)
                                        <th class="text-end">{{ $label }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($rows as $row)
                                    <tr>
                                        <td>{{ $loop->iteration }}</td>
                                        <td>{{ $row['year'] }}</td>
                                        <td>{{ $row['party'] }} @unless($row['mapped']) <span class="badge text-bg-secondary">Unmapped</span> @endunless</td>
                                        <td>{{ $row['employee'] }}</td>
                                        <td>{{ $row['state'] }}</td>
                                        @foreach([$row['pending'], ...$row['buckets']] as $amount)
                                            <td data-order="{{ $amount }}" class="text-end {{ $loop->first ? 'fw-semibold table-primary' : '' }}">{{ $amount || $loop->first ? number_format($amount / 100, 2) : '' }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="table-light fw-bold">
                                <tr>
                                    <th> Total </th><th></th><th></th><th></th><th></th>
                                    @foreach(['Pending', ...$buckets] as $label)
                                        <th class="text-end"></th>
                                    @endforeach
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>
@endsection

@push('scripts')
<script>
$(function () {
    const money = new Intl.NumberFormat('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const table = $('#ageing').DataTable({
        order: [], pageLength: 50, autoWidth: false,
        dom: '<"d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"lBf>rtip',
        buttons: [{extend: 'csvHtml5', text: 'Export CSV', title: 'Party Outstanding Ageing', footer: true}],
        columnDefs: [{targets: 0, searchable: false, orderable: false}],
        language: {emptyTable: 'No outstanding invoices available.'},
        footerCallback: function () {
            const api = this.api();
            for (let i = 5; i < 13; i++) {
                const column = api.column(i, {search: 'applied'});
                const total = column.nodes().toArray().reduce((sum, cell) => sum + Number(cell.dataset.order), 0);
                column.footer().textContent = money.format(total / 100);
            }
        }
    });
    $('.ageing-filter').on('change', function () {
        const value = $.fn.dataTable.util.escapeRegex(this.value);
        table.column(Number(this.dataset.column)).search(value ? '^' + value + '$' : '', true, false).draw();
    });
    $('#clear-ageing').on('click', function () {
        $('.ageing-filter').val('');
        table.search('').columns().search('').draw();
    });
});
</script>
@endpush
