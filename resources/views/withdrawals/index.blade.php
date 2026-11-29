@extends('layout.dashboard-layout')

@section('css')
    <link rel="stylesheet" href="{{ asset('assets/bundles/datatables/datatables.min.css') }}">
    <link rel="stylesheet"
        href="{{ asset('assets/bundles/datatables/DataTables-1.10.16/css/dataTables.bootstrap4.min.css') }}">
@endsection

@section('content')
    @php
        $statusLabels = ['pending' => 'Pending', 'success' => 'Approved', 'failed' => 'Rejected'];
        $statusLabel = $statusLabels[$status];
        $exportFilters = array_merge(request()->except('page'), ['status' => $status]);
    @endphp

    <div class="main-content">
        <section class="section">
            <div class="section-body">
                {{-- @if (session('success'))
                    <div class="alert alert-success">{{ session('success') }}</div>
                @endif
                @if (session('error'))
                    <div class="alert alert-danger">{{ session('error') }}</div>
                @endif --}}

                <div class="card">
                    <div class="card-header"
                        style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <h4>{{ $statusLabel }} Withdrawals List</h4>
                        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                            @include('components.preview-button', [
                                'apiUrl' => route('withdrawals.preview'),
                                'previewTitle' => 'Withdrawals Data Preview',
                                'queryParams' => $exportFilters,
                                'buttonLabel' => 'Preview',
                            ])
                            @include('components.export-button', [
                                'apiUrl' => route('withdrawals.export'),
                                'fileName' => 'withdrawals_' . $status,
                                'queryParams' => $exportFilters,
                                'buttonLabel' => 'Export',
                            ])
                        </div>
                    </div>
                    <div class="card-body">
                        @include('components.date-range-filter')

                        <div class="table-responsive">
                            <table class="table table-striped" id="withdrawals-table">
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
                                        @if ($status === 'pending')
                                            <th>Action</th>
                                        @endif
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
                                            <td>
                                                <span
                                                    class="badge {{ $status === 'success' ? 'badge-success' : ($status === 'failed' ? 'badge-danger' : 'badge-warning') }}">
                                                    {{ $statusLabel }}
                                                </span>
                                            </td>
                                            <td>{{ $withdrawal->created_at?->format('d M Y, h:i A') }}</td>
                                            <td>{{ $withdrawal->completed_at?->format('d M Y, h:i A') }}</td>
                                            @if ($status === 'pending')
                                                <td class="d-flex">
                                                    <form method="POST"
                                                        action="{{ route('withdrawals.updateStatus', $withdrawal) }}"
                                                        class="mr-2">
                                                        @csrf
                                                        <input type="hidden" name="status" value="success">
                                                        <button type="submit" class="btn btn-success btn-sm">
                                                            Approve
                                                        </button>
                                                    </form>
                                                    <form method="POST"
                                                        action="{{ route('withdrawals.updateStatus', $withdrawal) }}">
                                                        @csrf
                                                        <input type="hidden" name="status" value="failed">
                                                        <button type="submit" class="btn btn-danger btn-sm">
                                                            Reject
                                                        </button>
                                                    </form>
                                                </td>
                                            @endif
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="{{ $status === 'pending' ? 9 : 8 }}" class="text-center">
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
            const withdrawalsTable = $('#withdrawals-table').DataTable({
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
                if (!target) {
                    return;
                }

                const search = withdrawalsTable.search().trim();
                const exportButton = target.closest('.export-btn');
                if (exportButton) {
                    const queryParams = JSON.parse(exportButton.dataset.queryParams || '{}');
                    if (search) {
                        queryParams.search = search;
                    } else {
                        delete queryParams.search;
                    }
                    exportButton.dataset.queryParams = JSON.stringify(queryParams);
                }

                const previewButton = target.closest('.preview-btn');
                if (previewButton) {
                    const previewUrl = new URL(previewButton.href);
                    if (search) {
                        previewUrl.searchParams.set('search', search);
                    } else {
                        previewUrl.searchParams.delete('search');
                    }
                    previewButton.href = previewUrl.toString();
                }
            }, true);
        });
    </script>
@endsection
