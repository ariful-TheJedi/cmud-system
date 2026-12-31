<?php

namespace App\Models\Finance;

use Illuminate\Database\Eloquent\Model;
use App\Models\Security\User;
use App\Support\Access\BranchAccess;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

class AccountTransfer extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope('assigned_branches', function ($query): void {
            $user = Auth::user();
            $ids = $user instanceof User ? BranchAccess::ids($user) : null;
            if ($ids !== null) $query->whereHas('fromAccount')->whereHas('toAccount');
        });
    }

    protected $fillable = ['transfer_number', 'from_financial_account_id', 'to_financial_account_id', 'amount', 'transferred_at', 'transaction_reference', 'proof_file_path', 'status', 'approved_by', 'approved_at', 'confirmed_by', 'confirmed_at', 'rejection_reason', 'recorded_by', 'notes'];
    protected function casts(): array { return ['amount' => 'decimal:2', 'transferred_at' => 'datetime', 'approved_at' => 'datetime', 'confirmed_at' => 'datetime']; }
    public function fromAccount(): BelongsTo { return $this->belongsTo(FinancialAccount::class, 'from_financial_account_id'); }
    public function toAccount(): BelongsTo { return $this->belongsTo(FinancialAccount::class, 'to_financial_account_id'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }
    public function confirmer(): BelongsTo { return $this->belongsTo(User::class, 'confirmed_by'); }
    public function recorder(): BelongsTo { return $this->belongsTo(User::class, 'recorded_by'); }
}
