<?php

namespace App\Models\Institute;

use App\Models\Academy\Certificate\CertificateTemplate;
use App\Models\Academy\ClassRoutine;
use App\Models\Academy\CommunicationGroup;
use App\Models\Academy\Course;
use App\Models\Academy\Student;
use App\Models\Academy\Teacher;
use App\Models\Finance\FinancialAccount;
use App\Models\Finance\InstituteExpenseType;
use App\Models\Finance\PaymentMethod;
use App\Models\Finance\StudentExpenseType;
use App\Modules\Institute\Policies\SingleInstitutePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Institute extends Model
{
    /** Prevent a second institute from being created through Eloquent workflows. */
    protected static function booted(): void
    {
        static::creating(static function (): void {
            app(SingleInstitutePolicy::class)->assertCanCreate();
        });
    }

    protected $fillable = [
        'code',
        'name',
        'phone',
        'email',
        'tin_number',
        'bin_number',
        'website',
        'address',
        'logo_path',
        'site_icon_path',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    public function stuff(): HasMany
    {
        return $this->hasMany(Stuff::class);
    }

    public function assetCategories(): HasMany
    {
        return $this->hasMany(AssetCategory::class);
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }

    public function certificateTemplates(): HasMany
    {
        return $this->hasMany(CertificateTemplate::class);
    }

    /** @return HasMany<ClassRoutine, $this> */
    public function classRoutines(): HasMany
    {
        return $this->hasMany(ClassRoutine::class);
    }

    public function communicationGroups(): HasMany
    {
        return $this->hasMany(CommunicationGroup::class);
    }

    public function teachers(): HasMany
    {
        return $this->hasMany(Teacher::class);
    }

    public function studentExpenseTypes(): HasMany
    {
        return $this->hasMany(StudentExpenseType::class);
    }

    public function instituteExpenseTypes(): HasMany
    {
        return $this->hasMany(InstituteExpenseType::class);
    }

    public function paymentMethods(): HasMany
    {
        return $this->hasMany(PaymentMethod::class);
    }

    public function financialAccounts(): HasMany
    {
        return $this->hasMany(FinancialAccount::class);
    }
}
