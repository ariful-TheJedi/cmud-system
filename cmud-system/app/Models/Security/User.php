<?php

namespace App\Models\Security;

use App\Models\Academy\Certificate\CertificateDelivery;
use App\Models\Academy\CoursePriceVersion;
use App\Models\Academy\Enrollment;
use App\Models\Finance\AccountTransfer;
use App\Models\Finance\InstituteExpense;
use App\Models\Finance\InstituteExpensePayment;
use App\Models\Finance\InstituteExpensePriceVersion;
use App\Models\Finance\InstituteIncomeBill;
use App\Models\Finance\InstituteOtherIncomeBillPayment;
use App\Models\Finance\StudentExpense;
use App\Models\Finance\StudentExpensePayment;
use App\Models\Finance\StudentExpensePriceVersion;
use App\Models\Finance\StudentTuitionPayment;
use App\Models\Institute\Branch;
use App\Models\Institute\StockPriceVersion;
use App\Models\Institute\Stuff;
use App\Models\Institute\StuffAssignment;
use Database\Factories\Security\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'phone', 'designation', 'is_active', 'is_super_admin', 'branch_id', 'branch_access_mode'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    protected $appends = ['avatar'];

    public function getAvatarAttribute(): ?string
    {
        $disk = Storage::disk('public');

        return $this->photo_path && $disk->exists($this->photo_path)
            ? $disk->url($this->photo_path)
            : null;
    }

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_active' => 'boolean',
            'is_super_admin' => 'boolean',
            'branch_access_mode' => 'string',
        ];
    }

    /** @return BelongsToMany<Permission, $this> Permissions assigned directly to this user. */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'user_permissions');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsToMany<Branch, $this> Branches allowed when scope is assigned. */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'user_branches');
    }

    public function stuff(): HasOne
    {
        return $this->hasOne(Stuff::class);
    }

    public function stuffAssignments(): HasManyThrough
    {
        return $this->hasManyThrough(StuffAssignment::class, Stuff::class, 'user_id', 'stuff_id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(Session::class);
    }

    public function passwordResetTokens(): HasMany
    {
        return $this->hasMany(PasswordResetToken::class, 'email', 'email');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'actor_user_id');
    }

    public function approvedCoursePriceVersions(): HasMany
    {
        return $this->hasMany(CoursePriceVersion::class, 'approved_by');
    }

    public function approvedStockPriceVersions(): HasMany
    {
        return $this->hasMany(StockPriceVersion::class, 'approved_by');
    }

    public function approvedTuitionWaivers(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'tuition_waiver_approved_by');
    }

    public function verifiedTuitionPayments(): HasMany
    {
        return $this->hasMany(StudentTuitionPayment::class, 'verified_by');
    }

    public function recordedTuitionPayments(): HasMany
    {
        return $this->hasMany(StudentTuitionPayment::class, 'recorded_by');
    }

    public function approvedStudentExpensePrices(): HasMany
    {
        return $this->hasMany(StudentExpensePriceVersion::class, 'approved_by');
    }

    public function approvedStudentExpenseWaivers(): HasMany
    {
        return $this->hasMany(StudentExpense::class, 'waiver_approved_by');
    }

    public function recordedStudentExpenses(): HasMany
    {
        return $this->hasMany(StudentExpense::class, 'recorded_by');
    }

    public function verifiedStudentExpensePayments(): HasMany
    {
        return $this->hasMany(StudentExpensePayment::class, 'verified_by');
    }

    public function recordedStudentExpensePayments(): HasMany
    {
        return $this->hasMany(StudentExpensePayment::class, 'recorded_by');
    }

    public function approvedInstituteExpensePrices(): HasMany
    {
        return $this->hasMany(InstituteExpensePriceVersion::class, 'approved_by');
    }

    public function approvedInstituteExpenses(): HasMany
    {
        return $this->hasMany(InstituteExpense::class, 'approved_by');
    }

    public function recordedInstituteExpenses(): HasMany
    {
        return $this->hasMany(InstituteExpense::class, 'recorded_by');
    }

    public function approvedInstituteIncomeBills(): HasMany
    {
        return $this->hasMany(InstituteIncomeBill::class, 'approved_by');
    }

    public function recordedInstituteIncomeBills(): HasMany
    {
        return $this->hasMany(InstituteIncomeBill::class, 'recorded_by');
    }

    public function verifiedInstituteExpensePayments(): HasMany
    {
        return $this->hasMany(InstituteExpensePayment::class, 'verified_by');
    }

    public function recordedInstituteExpensePayments(): HasMany
    {
        return $this->hasMany(InstituteExpensePayment::class, 'recorded_by');
    }

    public function receivedOtherIncomeBillPayments(): HasMany
    {
        return $this->hasMany(InstituteOtherIncomeBillPayment::class, 'received_by');
    }

    public function verifiedOtherIncomeBillPayments(): HasMany
    {
        return $this->hasMany(InstituteOtherIncomeBillPayment::class, 'verified_by');
    }

    public function recordedOtherIncomeBillPayments(): HasMany
    {
        return $this->hasMany(InstituteOtherIncomeBillPayment::class, 'recorded_by');
    }

    public function approvedAccountTransfers(): HasMany
    {
        return $this->hasMany(AccountTransfer::class, 'approved_by');
    }

    public function confirmedAccountTransfers(): HasMany
    {
        return $this->hasMany(AccountTransfer::class, 'confirmed_by');
    }

    public function recordedAccountTransfers(): HasMany
    {
        return $this->hasMany(AccountTransfer::class, 'recorded_by');
    }

    /** @return HasMany<CertificateDelivery, $this> */
    public function certificateDeliveries(): HasMany
    {
        return $this->hasMany(CertificateDelivery::class, 'delivered_by');
    }
}
