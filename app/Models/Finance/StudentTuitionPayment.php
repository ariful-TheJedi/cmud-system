<?php

namespace App\Models\Finance;

use App\Models\Academy\Enrollment;
use Database\Factories\Finance\StudentTuitionPaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Security\User;
use App\Support\Access\BranchAccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentTuitionPayment extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope('assigned_branches', function ($query): void {
            $user = Auth::user(); $ids = $user instanceof User ? BranchAccess::ids($user) : null;
            if ($ids !== null) $query->whereHas('enrollment', fn ($enrollment) => $enrollment->whereIn('branch_id', $ids));
        });
    }

    /** @use HasFactory<StudentTuitionPaymentFactory> */
    use HasFactory;

    protected static function newFactory(): StudentTuitionPaymentFactory
    {
        return StudentTuitionPaymentFactory::new();
    }

    protected $fillable = ['enrollment_id', 'payment_number', 'payment_method_id', 'financial_account_id', 'amount', 'paid_at', 'transaction_reference', 'payer_phone', 'proof_file_path', 'status', 'verification_method', 'verified_at', 'verified_by', 'verification_reference', 'verification_response', 'rejection_reason', 'recorded_by', 'notes'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_at' => 'datetime', 'verified_at' => 'datetime', 'verification_response' => 'array'];
    }

    /** @return BelongsTo<Enrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /** @return BelongsTo<FinancialAccount, $this> */
    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class);
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
