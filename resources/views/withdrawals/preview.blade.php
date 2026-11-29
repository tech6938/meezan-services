@extends('layout.dashboard-layout')

@section('css')
    <link rel="stylesheet" href="{{ asset('assets/bundles/datatables/datatables.min.css') }}">
    <link rel="stylesheet"
        href="{{ asset('assets/bundles/datatables/DataTables-1.10.16/css/dataTables.bootstrap4.min.css') }}">
    <style>
        .preview-badge {
            background: #4CAF50;
            color: white;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }

        .filter-info {
            background: #f8f9fa;
            padding: 10px 15px;
            border-radius: 6px;
            margin-bottom: 20px;
            font-size: 13px;
            border-left: 3px solid #4CAF50;
        }

        .preview-note {
            background-color: #fff3cd;
            border-left: 4px solid #ffc107;
            padding: 10px 15px;
            margin-bottom: 20px;
            border-radius: 4px;
            font-size: 13px;
            color: #856404;
        }
    </style>
@endsection

@section('content')
    @php
        $statusLabels = ['pending' => 'Pending', 'success' => 'Approved', 'failed' => 'Rejected'];
        $statusLabel = $statusLabels[$status];
        $statusRoutes = [
            'pending' => 'withdrawals.pending',
            'success' => 'withdrawals.approved',
            'failed' => 'withdrawals.rejected',
        ];
        $exportFilters = array_merge(request()->except('page'), ['status' => $status]);
        $activeFilters = [];
        if (request('search')) {
            $activeFilters[] = 'Search: ' . request('search');
        }
        if (request('start_date')) {
            $activeFilters[] = 'From: ' . request('start_date');
        }
        if (request('end_date')) {
            $activeFilters[] = 'To: ' . request('end_date');
        }
    @endphp

    <div class="main-content">
        <section class="section">
            <div class="section-body">
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header"
                                style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                                <h4>{{ $statusLabel }} Withdrawals Preview <span class="preview-badge">Preview Mode</span></h4>
                                <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                                    <a href="{{ route($statusRoutes[$status], request()->except(['status', 'page'])) }}"
                                        class="btn btn-secondary">
                                        <i data-feather="arrow-left"></i> Back to List
                                    </a>
                                    <button onclick="window.print()" class="btn btn-info">
                                        <i data-feather="printer"></i> Print
                                    </button>
                                    @include('components.export-button', [
                                        'apiUrl' => route('withdrawals.export'),
                                        'fileName' => 'withdrawals_' . $status,
                                        'queryParams' => $exportFilters,
                                        'buttonLabel' => 'Export',
                                    ])
                                </div>
                            </div>

                            <div class="card-body">
                                @if (count($activeFilters))
                                    <div class="filter-info">
                                        <i data-feather="filter"></i>
                                        Applied Filters: <strong>{{ implode(' | ', $activeFilters) }}</strong>
                                    </div>
                                @endif

                                <div class="preview-note">
                                    <strong>Preview:</strong> This is the data included in the exported withdrawal file.
                                    Columns: ID, Customer, Amount, Account Number, Gateway, Status, Requested At, Completed At.
                                </div>

                                <div class="table-responsive">
                                    <table class="table table-striped" id="withdrawals-preview-table">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th>Customer</th>
                                                <th>Amount</th>
                                                <th>Account Number</th>
                                                <th>Gateway</th>
                                                <th>Status</th>
                                                <th>Requested At</th>
                                                <th>Completed At</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse ($withdrawals as $withdrawal)
                                                <tr>
                                                    <td>{{ $withdrawal->id }}</td>
                                                    <td>{{ $withdrawal->user?->name ?? 'Deleted customer' }}</td>
                                                    <td>{{ number_format((float) $withdrawal->booking_price, 2) }}</td>
                                                    <td>{{ $withdrawal->account_number }}</td>
                                                    <td>{{ $withdrawal->gateway }}</td>
                                                    <td>{{ $statusLabel }}</td>
                                                    <td>{{ $withdrawal->created_at?->format('d M Y, h:i A') }}</td>
                                                    <td>{{ $withdrawal->completed_at?->format('d M Y, h:i A') }}</td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="8" class="text-center">
                                                        No {{ strtolower($statusLabel) }} withdrawal requests found.
                                                    </td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

@section('js')
    <script src="{{ asset('assets/bundles/jquery/jquery.min.js') }}"></script>
    <script src="{{ asset('assets/bundles/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('assets/bundles/datatables/datatables.min.js') }}"></script>
    <script src="{{ asset('assets/bundles/datatables/DataTables-1.10.16/js/dataTables.bootstrap4.min.js') }}"></script>
    <script>
        $(document).ready(function() {
            const withdrawalsTable = $('#withdrawals-preview-table').DataTable({
                pageLength: 10,
                lengthMenu: [
                    [10, 25, 50, 100],
                    [10, 25, 50, 100]
                ],
                search: {
                    search: @json(request('search', ''))
                },
                order: []
            });

            document.addEventListener('click', function(event) {
                const target = event.target instanceof Element ? event.target : null;
                const exportButton = target && target.closest('.export-btn');
                if (!exportButton) {
                    return;
                }

                const search = withdrawalsTable.search().trim();
                const queryParams = JSON.parse(exportButton.dataset.queryParams || '{}');
                if (search) {
                    queryParams.search = search;
                } else {
                    delete queryParams.search;
                }
                exportButton.dataset.queryParams = JSON.stringify(queryParams);
            }, true);
        });
    </script>
@endsection
