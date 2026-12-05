<?php

namespace App\Modules\Finance\Services\FinancialAccount;

use App\Models\Finance\FinancialAccount;
use App\Modules\Institute\Policies\SingleInstitutePolicy;
use Illuminate\Support\Collection;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Illuminate\Validation\ValidationException;

/** Manage institute account details without mixing in transfer workflows. */
class FinancialAccountService
{
    public function __construct(private readonly SingleInstitutePolicy $institutePolicy)
    {
    }

    /** Return account details for the configured institute. */
    public function list(): Collection
    {
        $instituteId = $this->institutePolicy->currentId();
        if ($instituteId === null) {
            throw ValidationException::withMessages(['institute' => 'Configure the institute before adding accounts.']);
        }

        return FinancialAccount::query()->where('institute_id', $instituteId)
            ->with('branch:id,name')->orderBy('name')->get();
    }

    /** Save account information under the configured institute. */
    public function create(array $data): FinancialAccount
    {
        $instituteId = $this->institutePolicy->currentId();
        if ($instituteId === null) {
            throw ValidationException::withMessages(['institute' => 'Configure the institute before adding accounts.']);
        }

        if (! empty($data['branch_id']) && ! $this->institutePolicy->current()?->branches()->whereKey($data['branch_id'])->exists()) {
            throw ValidationException::withMessages(['branch_id' => 'Choose a branch belonging to this institute.']);
        }

        return FinancialAccount::query()->create([...$data, 'institute_id' => $instituteId]);
    }

    /** Update one account only when it belongs to this system's configured institute. */
    public function update(FinancialAccount $account, array $data): FinancialAccount
    {
        $this->assertInstituteAccount($account);
        $this->assertBranchBelongsToInstitute($data['branch_id'] ?? null);
        $account->update($data);

        return $account->fresh()->load('branch:id,name');
    }

    /** Delete an unused account; referenced financial history must remain intact. */
    public function delete(FinancialAccount $account): void
    {
        $this->assertInstituteAccount($account);
        $isReferenced = $account->studentTuitionPayments()->exists()
            || $account->studentExpensePayments()->exists()
            || $account->instituteExpensePayments()->exists()
            || $account->otherIncomeBillPayments()->exists()
            || $account->outgoingTransfers()->exists()
            || $account->incomingTransfers()->exists();

        if ($isReferenced) {
            throw new ConflictHttpException('This account has financial records and cannot be deleted. Deactivate it instead.');
        }

        $account->delete();
    }

    /** Reject accounts outside the single institute configured for this application. */
    private function assertInstituteAccount(FinancialAccount $account): void
    {
        if ($this->institutePolicy->currentId() !== (int) $account->institute_id) {
            abort(404);
        }
    }

    /** Reject a branch that belongs to a different institute. */
    private function assertBranchBelongsToInstitute(?int $branchId): void
    {
        if ($branchId === null) {
            return;
        }

        $institute = $this->institutePolicy->current();
        if ($institute === null || ! $institute->branches()->whereKey($branchId)->exists()) {
            throw ValidationException::withMessages(['branch_id' => 'Choose a branch belonging to this institute.']);
        }
    }
}
