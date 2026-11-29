<?php

namespace App\Http\Controllers;

use App\Models\CommissionLog;
use App\Models\Wallet;
use App\Exports\WithdrawalsExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\View\View;

class ManualWithdrawalController extends Controller
{
    private const STATUSES = ['pending', 'success', 'failed'];

    public function index(Request $request, ?string $pageStatus = null): View
    {
        $status = $pageStatus ?? $this->validatedStatus($request);
        $withdrawals = $this->withdrawalsQuery($request, $status)->get();

        return view('withdrawals.index', compact('status', 'withdrawals'));
    }

    public function preview(Request $request): View
    {
        $status = $this->validatedStatus($request);
        $withdrawals = $this->withdrawalsQuery($request, $status)->get();

        return view('withdrawals.preview', compact('status', 'withdrawals'));
    }

    public function export(Request $request)
    {
        $status = $this->validatedStatus($request);
        $withdrawals = $this->withdrawalsQuery($request, $status)->get();

        return Excel::download(
            new WithdrawalsExport($withdrawals),
            'withdrawals_' . $status . '_' . now()->format('Y-m-d_H-i-s') . '.xlsx'
        );
    }

    private function validatedStatus(Request $request): string
    {
        $validated = $request->validate([
            'status' => 'nullable|in:' . implode(',', self::STATUSES),
        ]);

        return $validated['status'] ?? 'pending';
    }

    private function withdrawalsQuery(Request $request, string $status): Builder
    {
        $filters = $request->validate([
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d|after_or_equal:start_date',
            'search' => 'nullable|string|max:255',
        ]);

        $query = CommissionLog::with('user')
            ->where('transaction_type', 'withdrawal')
            ->where('status', $status);

        if (!empty($filters['start_date'])) {
            $query->whereDate('created_at', '>=', $filters['start_date']);
        }

        if (!empty($filters['end_date'])) {
            $query->whereDate('created_at', '<=', $filters['end_date']);
        }

        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function (Builder $query) use ($search) {
                $query->where('id', 'like', '%' . $search . '%')
                    ->orWhere('booking_price', 'like', '%' . $search . '%')
                    ->orWhere('account_number', 'like', '%' . $search . '%')
                    ->orWhereHas('user', function (Builder $userQuery) use ($search) {
                        $userQuery->where('name', 'like', '%' . $search . '%');
                    });
            });
        }

        return $query->latest();
    }

    public function updateStatus(Request $request, CommissionLog $withdrawal): RedirectResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:success,failed',
        ]);

        $updated = DB::transaction(function () use ($withdrawal, $validated) {
            $lockedWithdrawal = CommissionLog::whereKey($withdrawal->id)
                ->where('transaction_type', 'withdrawal')
                // ->where('gateway', 'Manual')
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedWithdrawal->status !== 'pending') {
                return 'already_reviewed';
            }

            $update = [
                'status' => $validated['status'],
                'completed_at' => now(),
            ];

            $withdrawalAmount = round((float) $lockedWithdrawal->booking_price, 2);
            $deductedAmount = round(
                (float) $lockedWithdrawal->old_balance - (float) $lockedWithdrawal->new_balance,
                2
            );

            if (
                $validated['status'] === 'failed'
                && $withdrawalAmount > 0
                && $deductedAmount === $withdrawalAmount
            ) {
                $wallet = Wallet::where('user_id', $lockedWithdrawal->user_id)
                    ->lockForUpdate()
                    ->first();

                if (!$wallet) {
                    return 'wallet_missing';
                }

                $oldBalance = (float) $wallet->amount;
                $wallet->amount = $oldBalance + $withdrawalAmount;
                $wallet->save();

                $update['old_balance'] = $oldBalance;
                $update['new_balance'] = $wallet->amount;
            }

            $lockedWithdrawal->update($update);

            return 'updated';
        });

        if ($updated === 'wallet_missing') {
            return back()->with('error', 'Customer wallet was not found. The withdrawal remains pending.');
        }

        if ($updated === 'already_reviewed') {
            return back()->with('error', 'This withdrawal request has already been reviewed.');
        }

        return redirect()
            ->route($validated['status'] === 'success' ? 'withdrawals.approved' : 'withdrawals.rejected')
            ->with('success', 'Withdrawal request status updated successfully.');
    }
}
