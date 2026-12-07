<?php

namespace App\Models\Finance;

use Illuminate\Database\Eloquent\Model;
use App\Models\Security\User;
use App\Support\Access\BranchAccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InstituteExpensePayment extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope('assigned_branches', function ($query): void {
            $user = Auth::user(); $ids = $user instanceof User ? BranchAccess::ids($user) : null;
            if ($ids !== null) $query->whereHas('expense', fn ($expense) => $expense->whereIn('branch_id', $ids));
        });
    }

    protected $fillable = ['institute_expense_id', 'payment_number', 'payment_method_id', 'financial_account_id', 'amount', 'paid_at', 'transaction_reference', 'recipient_account_reference', 'proof_file_path', 'status', 'verification_method', 'verified_by', 'verified_at', 'verification_reference', 'verification_response', 'rejection_reason', 'recorded_by', 'notes'];
    protected function casts(): array { return ['amount' => 'decimal:2', 'paid_at' => 'datetime', 'verified_at' => 'datetime', 'verification_response' => 'array']; }
    public function expense(): BelongsTo { return $this->belongsTo(InstituteExpense::class, 'institute_expense_id'); }
    public function paymentMethod(): BelongsTo { return $this->belongsTo(PaymentMethod::class); }
    public function financialAccount(): BelongsTo { return $this->belongsTo(FinancialAccount::class); }
    public function verifier(): BelongsTo { return $this->belongsTo(User::class, 'verified_by'); }
    public function recorder(): BelongsTo { return $this->belongsTo(User::class, 'recorded_by'); }
}
