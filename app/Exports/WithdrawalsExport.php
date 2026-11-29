<?php

namespace App\Exports;

use App\Models\CommissionLog;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class WithdrawalsExport implements FromCollection, WithHeadings, WithMapping, ShouldAutoSize
{
    public function __construct(private Collection $withdrawals)
    {
    }

    public function collection(): Collection
    {
        return $this->withdrawals;
    }

    public function headings(): array
    {
        return [
            'ID',
            'Customer',
            'Amount',
            'Account Number',
            'Gateway',
            'Status',
            'Requested At',
            'Completed At',
        ];
    }

    public function map($withdrawal): array
    {
        return [
            $withdrawal->id,
            $withdrawal->user?->name ?? 'Deleted customer',
            (float) $withdrawal->booking_price,
            $withdrawal->account_number,
            $withdrawal->gateway,
            ['pending' => 'Pending', 'success' => 'Approved', 'failed' => 'Rejected'][$withdrawal->status]
                ?? ucfirst($withdrawal->status),
            $withdrawal->created_at?->format('Y-m-d H:i:s'),
            $withdrawal->completed_at?->format('Y-m-d H:i:s'),
        ];
    }
}
