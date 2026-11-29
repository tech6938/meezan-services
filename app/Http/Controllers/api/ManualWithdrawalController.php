<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use App\Models\BookingRequest;
use App\Models\CommissionLog;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ManualWithdrawalController extends Controller
{
    public function history(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);

        $user = $request->user();
        if (!$user instanceof User) {
            return response()->json([
                'status' => false,
                'message' => 'Only customer accounts can view withdrawal history.',
            ], 403);
        }

        $withdrawals = CommissionLog::query()
            ->where('user_id', $user->id)
            ->where('transaction_type', 'withdrawal')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($validated['per_page'] ?? 15);

        $data = $withdrawals->getCollection()
            ->map(fn (CommissionLog $withdrawal): array => [
                'id' => $withdrawal->id,
                'transaction_reference' => $withdrawal->transaction_reference,
                'transaction_type' => $withdrawal->transaction_type,
                'gateway' => $withdrawal->gateway,
                'account_number' => $withdrawal->account_number,
                'account_title' => $withdrawal->account_title,
                'amount' => (float) $withdrawal->booking_price,
                'status' => $withdrawal->status,
                'old_balance' => (float) $withdrawal->old_balance,
                'new_balance' => (float) $withdrawal->new_balance,
                'requested_at' => $withdrawal->created_at?->toISOString(),
                'completed_at' => $withdrawal->completed_at?->toISOString(),
            ])
            ->values();

        $profile = [
            'lifetime_earning' => (float) ($user->referral_total_earned ?? 0),
            'available_balance' => (float) ($user->wallet?->amount ?? 0),
            'total_withdrawal' => (float) CommissionLog::query()
                ->where('user_id', $user->id)
                ->where('transaction_type', 'withdrawal')
                ->where('status', 'success')
                ->sum('booking_price'),
            'complete_bookings' => BookingRequest::query()
                ->whereIn('user_id', $user->referrals()->select('id'))
                ->where('status', 'complete_booking')
                ->count(),
                'total_referrals' => (float) ($user->referral_total_referrals ?? 0),
        ];

        return response()->json([
            'status' => true,
            'message' => 'Withdrawal transaction history fetched successfully.',
            'profile' => $profile,
            'data' => $data,
            // 'pagination' => [
            //     'current_page' => $withdrawals->currentPage(),
            //     'last_page' => $withdrawals->lastPage(),
            //     'per_page' => $withdrawals->perPage(),
            //     'total' => $withdrawals->total(),
            // ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:1',
            'account_title' => 'required|string',
            'account_number' => 'required|string',
            'gateway' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $actor = Auth::guard('api')->user();

        if (!$actor) {
            return response()->json([
                'status' => false,
                'message' => 'User not authenticated',
            ], 401);
        }

        $amount = (float) $request->input('amount');
        $account = $request->input('account_number');
        $title = $request->input('account_title');
        $gateway = $request->input('gateway');
        $txnRefNo = 'T' . now('Asia/Karachi')->format('YmdHis') . random_int(100, 999);

        try {
            [$wallet, $transaction] = DB::transaction(function () use ($actor, $amount, $txnRefNo, $account, $title, $gateway, $validator) {
                $wallet = Wallet::where('user_id', $actor->id)
                    ->lockForUpdate()
                    ->first();

                if (!$wallet) {
                    $wallet = Wallet::create([
                        'user_id' => $actor->id,
                        'amount' => 0,
                    ]);
                }

                if ((float) $wallet->amount < $amount) {
                    throw new \DomainException('Insufficient wallet balance');
                }

                $oldBalance = (float) $wallet->amount;
                $wallet->amount = $oldBalance - $amount;
                $wallet->save();

                $transaction = CommissionLog::create([
                    'user_id' => $actor->id,
                    'transaction_reference' => $txnRefNo,
                    'transaction_type' => 'withdrawal',
                    'gateway' => $gateway,
                    'commission_type' => 'withdrawal',
                    'account_number' => $account,
                    'account_title' => $title,
                    'commission_rate' => 0,
                    'booking_price' => $amount,
                    'commission_deducted' => 0.00,
                    'old_balance' => $oldBalance,
                    'new_balance' => $wallet->amount,
                    'status' => 'pending',
                ]);

                return [$wallet, $transaction];
            });
        } catch (\DomainException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Failed to reserve JazzCash withdrawal', [
                'reference' => $txnRefNo,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Unable to initialize withdrawal.',
            ], 500);
        }

        return response()->json([
            'status' => true,
            'message' => 'Withdrawal request submitted successfully.',
            'data' => [
                    'transaction_reference' => $txnRefNo,
                    'transaction_id' => $transaction->id,
                ],
        ], 201);
    }
}
