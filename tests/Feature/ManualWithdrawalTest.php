<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\CommissionLog;
use App\Models\User;
use App\Exports\WithdrawalsExport;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class ManualWithdrawalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->decimal('referral_total_earned', 12, 2)->default(0);
            $table->unsignedInteger('referral_total_referrals')->default(0);
            $table->timestamps();
        });

        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->boolean('is_super_admin')->default(false);
            $table->timestamps();
        });

        Schema::create('commission_logs', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_reference')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('transaction_type')->default('commission');
            $table->string('gateway')->default('Commission');
            $table->string('commission_type');
            $table->decimal('commission_rate', 10, 2);
            $table->decimal('booking_price', 10, 2);
            $table->decimal('commission_deducted', 10, 2);
            $table->decimal('old_balance', 10, 2);
            $table->decimal('new_balance', 10, 2);
            $table->string('status')->default('pending');
            $table->json('response_data')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        $migration = require database_path('migrations/2026_11_16_000001_add_mobile_number_to_commission_logs_table.php');
        $migration->up();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('commission_logs');
        Schema::dropIfExists('wallets');
        Schema::dropIfExists('admins');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_customer_can_submit_a_manual_withdrawal_request(): void
    {
        $user = User::create(['name' => 'Customer']);
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/manual-withdrawals', [
            'amount' => 1250,
            'account_number' => '03001234567',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.user_id', $user->id)
            ->assertJsonPath('data.transaction_type', 'withdrawal')
            ->assertJsonPath('data.gateway', 'Manual');

        $this->assertDatabaseHas('commission_logs', [
            'user_id' => $user->id,
            'booking_price' => 1250,
            'account_number' => '03001234567',
            'transaction_type' => 'withdrawal',
            'gateway' => 'Manual',
            'status' => 'pending',
        ]);
    }

    public function test_customer_cannot_submit_an_invalid_manual_withdrawal_request(): void
    {
        Sanctum::actingAs(User::create(['name' => 'Customer']));

        $this->postJson('/api/manual-withdrawals', [
            'amount' => 0,
            'account_number' => 'invalid',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['amount', 'account_number']);

        $this->assertDatabaseCount('commission_logs', 0);
    }

    public function test_customer_can_view_only_their_withdrawal_transaction_history(): void
    {
        $user = User::create(['name' => 'Customer']);
        $otherUser = User::create(['name' => 'Other Customer']);
        $user->update([
            'referral_total_earned' => 80,
            'referral_total_referrals' => 4,
        ]);
        \App\Models\Wallet::create([
            'user_id' => $user->id,
            'amount' => 750,
        ]);

        $this->getJson('/api/withdrawals-history')->assertUnauthorized();

        Sanctum::actingAs($user);

        $withdrawal = CommissionLog::create([
            'user_id' => $user->id,
            'transaction_reference' => 'WD-100',
            'transaction_type' => 'withdrawal',
            'gateway' => 'Manual',
            'commission_type' => 'withdrawal',
            'commission_rate' => 0,
            'booking_price' => 1250,
            'commission_deducted' => 1250,
            'old_balance' => 2000,
            'new_balance' => 750,
            'account_number' => '03001234567',
            'status' => 'pending',
        ]);

        CommissionLog::create([
            'user_id' => $otherUser->id,
            'transaction_type' => 'withdrawal',
            'gateway' => 'Manual',
            'commission_type' => 'withdrawal',
            'commission_rate' => 0,
            'booking_price' => 500,
            'commission_deducted' => 500,
            'old_balance' => 1000,
            'new_balance' => 500,
            'account_number' => '03007654321',
            'status' => 'success',
        ]);

        CommissionLog::create([
            'user_id' => $user->id,
            'transaction_type' => 'deposit',
            'gateway' => 'Manual',
            'commission_type' => 'deposit',
            'commission_rate' => 0,
            'booking_price' => 300,
            'commission_deducted' => 300,
            'old_balance' => 750,
            'new_balance' => 1050,
            'status' => 'success',
        ]);

        $response = $this->getJson('/api/withdrawals-history?per_page=10')
            ->assertOk()
            ->assertJsonPath('data.0.id', $withdrawal->id)
            ->assertJsonPath('data.0.transaction_reference', 'WD-100')
            ->assertJsonPath('data.0.gateway', 'Manual')
            ->assertJsonPath('data.0.account_number', '03001234567')
            ->assertJsonPath('data.0.amount', 1250)
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('profile.lifetime_earning', 80)
            ->assertJsonPath('profile.available_balance', 750)
            ->assertJsonPath('profile.total_withdrawal', 1250)
            ->assertJsonPath('profile.total_referrals', 4);

        $this->assertFalse(array_is_list($response->json('profile')));
    }

    public function test_admin_can_approve_or_reject_only_pending_requests(): void
    {
        $admin = Admin::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'password',
            'is_super_admin' => true,
        ]);
        $this->actingAs($admin, 'admin');

        $approved = CommissionLog::create([
            'user_id' => User::create(['name' => 'Customer'])->id,
            'transaction_type' => 'withdrawal',
            'gateway' => 'Manual',
            'commission_type' => 'withdrawal',
            'commission_rate' => 0,
            'booking_price' => 100,
            'commission_deducted' => 100,
            'old_balance' => 0,
            'new_balance' => 0,
            'account_number' => '03001234567',
            'status' => 'pending',
        ]);

        $this->post(route('withdrawals.updateStatus', $approved), ['status' => 'success'])
            ->assertRedirect(route('withdrawals.approved'));

        $this->assertDatabaseHas('commission_logs', [
            'id' => $approved->id,
            'status' => 'success',
        ]);

        $this->post(route('withdrawals.updateStatus', $approved), ['status' => 'failed'])
            ->assertSessionHas('error');

        $rejected = CommissionLog::create([
            'user_id' => User::create(['name' => 'Another Customer'])->id,
            'transaction_type' => 'withdrawal',
            'gateway' => 'Manual',
            'commission_type' => 'withdrawal',
            'commission_rate' => 0,
            'booking_price' => 200,
            'commission_deducted' => 200,
            'old_balance' => 0,
            'new_balance' => 0,
            'account_number' => '03007654321',
            'status' => 'pending',
        ]);

        $this->post(route('withdrawals.updateStatus', $rejected), ['status' => 'failed'])
            ->assertRedirect(route('withdrawals.rejected'));

        $this->assertDatabaseHas('commission_logs', [
            'id' => $rejected->id,
            'status' => 'failed',
        ]);

        $jazzCashWithdrawal = CommissionLog::create([
            'user_id' => User::create(['name' => 'Another Customer'])->id,
            'transaction_type' => 'withdrawal',
            'gateway' => 'JazzCash',
            'commission_type' => 'withdrawal',
            'commission_rate' => 0,
            'booking_price' => 300,
            'commission_deducted' => 300,
            'old_balance' => 0,
            'new_balance' => 0,
            'status' => 'pending',
        ]);

        $this->post(route('withdrawals.updateStatus', $jazzCashWithdrawal), ['status' => 'success'])
            ->assertNotFound();

        $this->assertDatabaseHas('commission_logs', [
            'id' => $jazzCashWithdrawal->id,
            'status' => 'pending',
        ]);
    }

    public function test_admin_can_open_each_withdrawal_status_page(): void
    {
        $admin = Admin::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'password',
            'is_super_admin' => true,
        ]);
        $this->actingAs($admin, 'admin');

        $this->get(route('withdrawals.pending'))
            ->assertOk()
            ->assertViewHas('status', 'pending');

        $this->get(route('withdrawals.approved'))
            ->assertOk()
            ->assertViewHas('status', 'success');

        $this->get(route('withdrawals.rejected'))
            ->assertOk()
            ->assertViewHas('status', 'failed');
    }

    public function test_withdrawal_preview_and_export_use_the_selected_filters(): void
    {
        $admin = Admin::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'password',
            'is_super_admin' => true,
        ]);
        $this->actingAs($admin, 'admin');

        $user = User::create(['name' => 'Preview Customer']);
        $makeWithdrawal = function (string $status, string $mobileNumber, string $createdAt) use ($user) {
            $withdrawal = CommissionLog::create([
                'user_id' => $user->id,
                'transaction_type' => 'withdrawal',
                'gateway' => 'Manual',
                'commission_type' => 'withdrawal',
                'commission_rate' => 0,
                'booking_price' => 100,
                'commission_deducted' => 100,
                'old_balance' => 0,
                'new_balance' => 0,
                'account_number' => $mobileNumber,
                'status' => $status,
            ]);
            $withdrawal->forceFill(['created_at' => $createdAt])->save();

            return $withdrawal;
        };

        $included = $makeWithdrawal('success', '03001234567', '2026-03-15 10:00:00');
        $makeWithdrawal('success', '03007654321', '2026-03-20 10:00:00');
        $makeWithdrawal('pending', '03001112222', '2026-03-15 10:00:00');

        $filters = [
            'status' => 'success',
            'start_date' => '2026-03-15',
            'end_date' => '2026-03-16',
            'search' => 'Preview Customer',
        ];

        $this->get(route('withdrawals.preview', $filters))
            ->assertOk()
            ->assertViewHas('withdrawals', function ($withdrawals) use ($included) {
                return $withdrawals->pluck('id')->all() === [$included->id];
            });

        Excel::fake();
        $fileName = 'withdrawals_success_' . now()->format('Y-m-d_H-i-s') . '.xlsx';

        $this->get(route('withdrawals.export', $filters))->assertOk();

        Excel::assertDownloaded($fileName, function (WithdrawalsExport $export) use ($included) {
            return $export->collection()->pluck('id')->all() === [$included->id]
                && $export->headings()[3] === 'Account Number'
                && $export->headings()[4] === 'Gateway'
                && $export->map($included)[4] === 'Manual';
        });
    }

    public function test_admin_can_download_withdrawals_as_an_excel_file(): void
    {
        $admin = Admin::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'password',
            'is_super_admin' => true,
        ]);
        $this->actingAs($admin, 'admin');

        $user = User::create(['name' => 'Export Customer']);
        CommissionLog::create([
            'user_id' => $user->id,
            'transaction_type' => 'withdrawal',
            'gateway' => 'Manual',
            'commission_type' => 'withdrawal',
            'commission_rate' => 0,
            'booking_price' => 100,
            'commission_deducted' => 100,
            'old_balance' => 0,
            'new_balance' => 0,
            'account_number' => '03001234567',
            'status' => 'pending',
        ]);

        $response = $this->get(route('withdrawals.export', ['status' => 'pending']))
            ->assertOk()
            ->assertDownload();

        $this->assertMatchesRegularExpression(
            '/withdrawals_pending_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}\.xlsx/',
            $response->headers->get('content-disposition')
        );
    }
}
