<?php

namespace App\Models\Finance;

use App\Models\Academy\Enrollment;
use App\Models\Academy\Student;
use App\Models\Academy\StudentStageRecord;
use App\Models\Institute\Branch;
use App\Models\Security\User;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\ScopesToAssignedBranches;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property-read Enrollment|null $enrollment
 * @property-read StudentStageRecord|null $stageRecord
 */
class StudentExpense extends Model
{
    use ScopesToAssignedBranches;

    protected $fillable = ['expense_number', 'student_id', 'enrollment_id', 'student_stage_record_id', 'branch_id', 'student_expense_type_id', 'student_expense_price_version_id', 'description', 'quantity', 'unit_amount', 'waiver_amount', 'waiver_reason', 'waiver_approved_by', 'waiver_approved_at', 'issued_on', 'due_on', 'status', 'cancelled_at', 'cancellation_reason', 'recorded_by', 'notes'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'unit_amount' => 'decimal:2', 'waiver_amount' => 'decimal:2', 'waiver_approved_at' => 'datetime', 'issued_on' => 'date', 'due_on' => 'date', 'cancelled_at' => 'datetime'];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<Enrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /** @return BelongsTo<StudentStageRecord, $this> */
    public function stageRecord(): BelongsTo
    {
        return $this->belongsTo(StudentStageRecord::class, 'student_stage_record_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<StudentExpenseType, $this> */
    public function expenseType(): BelongsTo
    {
        return $this->belongsTo(StudentExpenseType::class, 'student_expense_type_id');
    }

    /** @return BelongsTo<StudentExpensePriceVersion, $this> */
    public function priceVersion(): BelongsTo
    {
        return $this->belongsTo(StudentExpensePriceVersion::class, 'student_expense_price_version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function waiverApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'waiver_approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return HasMany<StudentExpensePayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(StudentExpensePayment::class);
    }
}
