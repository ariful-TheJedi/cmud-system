<?php

use App\Models\Institute\Branch;
use App\Models\Institute\Institute;
use App\Models\Finance\AccountTransfer;
use App\Models\Finance\FinancialAccount;
use App\Models\Security\User;
use App\Models\Security\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('persists institute account information without creating transfer records', function (): void {
    $institute = Institute::query()->create([
        'code' => 'FIN-ACCOUNT', 'name' => 'Account Test Institute', 'phone' => '01700000021',
        'email' => 'account-test@example.test', 'address' => 'Test address', 'is_active' => true,
    ]);
    $branch = Branch::query()->create([
        'institute_id' => $institute->id, 'code' => 'FIN-BRANCH', 'name' => 'Finance Branch',
        'phone' => '01700000022', 'address' => 'Branch address', 'is_active' => true,
    ]);
    $user = User::query()->create([
        'name' => 'Finance User', 'email' => 'finance-user@example.test', 'password' => 'password',
        'is_active' => true, 'branch_id' => $branch->id,
    ]);
    $user->branches()->sync([$branch->id]);
    $permissionIds = collect(['finance.financial_accounts.view', 'finance.financial_accounts.create', 'finance.financial_accounts.update', 'finance.financial_accounts.delete'])
        ->map(fn (string $name): int => Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['label' => $name])->id);
    $user->permissions()->sync($permissionIds);

    $this->actingAs($user)->postJson('/api/v1/financial-accounts', [
        'branch_id' => $branch->id,
        'code' => 'BANK-001',
        'name' => 'Institute Main Bank',
        'account_type' => 'bank',
        'provider_name' => 'Example Bank',
        'account_holder_name' => 'Account Test Institute',
        'account_number' => '1234567890',
        'currency_code' => 'BDT',
        'opening_balance' => '25000.00',
        'opening_balance_as_of' => '2026-12-04',
    ])->assertCreated()->assertJsonPath('data.name', 'Institute Main Bank')
        ->assertJsonPath('data.branch.id', $branch->id);

    $this->actingAs($user)->getJson('/api/v1/financial-accounts')
        ->assertOk()->assertJsonCount(1, 'data');
    $accountId = (int) FinancialAccount::query()->value('id');
    $this->actingAs($user)->putJson("/api/v1/financial-accounts/{$accountId}", [
        'branch_id' => $branch->id,
        'code' => 'BANK-001',
        'name' => 'Updated Main Bank',
        'account_type' => 'bank',
        'provider_name' => 'Example Bank',
        'account_holder_name' => 'Account Test Institute',
        'account_number' => '1234567890',
        'currency_code' => 'BDT',
        'opening_balance' => '25000.00',
        'opening_balance_as_of' => '2026-12-04',
        'is_active' => true,
    ])->assertOk()->assertJsonPath('data.name', 'Updated Main Bank');

    $secondAccount = FinancialAccount::query()->create([
        'institute_id' => $institute->id,
        'branch_id' => $branch->id,
        'code' => 'CASH-001',
        'name' => 'Office Cash',
        'account_type' => 'cash',
        'currency_code' => 'BDT',
        'opening_balance' => '0.00',
        'opening_balance_as_of' => '2026-12-04',
        'is_active' => true,
    ]);
    $transfer = AccountTransfer::query()->create([
        'transfer_number' => 'TEST-TRANSFER-001',
        'from_financial_account_id' => $accountId,
        'to_financial_account_id' => $secondAccount->id,
        'amount' => '10.00',
        'transferred_at' => '2026-12-04 12:00:00',
        'status' => 'pending',
        'recorded_by' => $user->id,
    ]);
    $this->actingAs($user)->deleteJson("/api/v1/financial-accounts/{$accountId}")
        ->assertConflict();
    $transfer->delete();
    $secondAccount->delete();

    $this->actingAs($user)->deleteJson("/api/v1/financial-accounts/{$accountId}")
        ->assertOk();
    $this->assertDatabaseCount('financial_accounts', 0);
    $this->assertDatabaseCount('account_transfers', 0);
});
