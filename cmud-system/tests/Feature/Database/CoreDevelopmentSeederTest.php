<?php

use Database\Seeders\Development\CoreDevelopmentSeeder;
use App\Models\Academy\Enrollment;
use App\Modules\Academy\Services\AcademicProgress\AcademicProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('seeds schema-supported core scenario records with valid foreign keys', function (): void {
    $this->seed(CoreDevelopmentSeeder::class);

    expect(DB::table('institutes')->where('code', 'CMUD-DEV-CORE')->count())->toBe(1)
        ->and(DB::table('students')->where('student_code', 'DEV-CORE-STU-001')->count())->toBe(1)
        ->and(DB::table('enrollments')->where('student_id', DB::table('students')->where('student_code', 'DEV-CORE-STU-001')->value('id'))->count())->toBe(0)
        ->and(DB::table('enrollments')->where('student_id', DB::table('students')->where('student_code', 'DEV-CORE-STU-003')->value('id'))->count())->toBe(2)
        ->and(DB::table('student_stage_records')->where('notes', 'like', '%CMUD-CORE:SD-ACA-004-%')->where('notes', 'not like', '%SD-ACA-004-VOLUME-%')->count())->toBe(4)
        ->and(DB::table('exam_records')->where('exam_name', 'Core Demonstration Exam')->count())->toBe(2)
        ->and(DB::table('certificates')->where('notes', 'like', '%CMUD-CORE:SD-ACA-006-%')->where('notes', 'not like', '%SD-ACA-006-VOLUME-%')->count())->toBe(2)
        ->and(DB::table('student_group_memberships')->where('notes', 'like', '%CMUD-CORE:SD-ACA-007-%')->where('notes', 'not like', '%SD-ACA-007-VOLUME-%')->count())->toBe(2)
        ->and(DB::table('student_tuition_payments')->where('payment_number', 'like', 'DEVCORE-TUIP-%')->where('payment_number', 'not like', 'DEVCORE-TUIP-VOL-%')->count())->toBe(7)
        ->and(DB::table('student_other_payments')->where('payment_number', 'DEVCORE-SEXP-PAY-001')->count())->toBe(1)
        ->and(DB::table('institute_expense_payments')->where('payment_number', 'DEVCORE-IEXP-PAY-001')->count())->toBe(1)
        ->and(DB::table('institute_other_income_bill_payment')->where('payment_number', 'DEVCORE-INCOME-PAY-001')->count())->toBe(1)
        ->and(DB::table('rooms')->where('code', 'DEV-RM-CTG-01')->exists())->toBeTrue()
        ->and(DB::table('stock_movements')->where('notes', 'like', '%CMUD-CORE:SD-INS-%')->count())->toBe(3)
        ->and(DB::table('audit_logs')->count())->toBe(0)
        ->and(DB::table('sessions')->count())->toBe(0)
        ->and(DB::table('password_reset_tokens')->count())->toBe(0);

    expect(DB::table('student_expense_price_versions')->whereIn('student_expense_type_id',
        DB::table('student_expense_types')->whereIn('code', ['DEV-STUDENT-OTHER-001', 'DEV-ACADEMIC-EXP-01', 'DEV-ACADEMIC-EXP-02', 'DEV-ACADEMIC-EXP-03'])->select('id'))
        ->whereNull('effective_to')->exists())->toBeFalse();

    $expensePayment = DB::table('student_other_payments')
        ->where('payment_number', 'DEVCORE-SEXP-PAY-001')
        ->first();

    expect(DB::table('student_expenses')->where('id', $expensePayment->student_expense_id)->exists())->toBeTrue()
        ->and(DB::table('payment_methods')->where('id', $expensePayment->payment_method_id)->exists())->toBeTrue()
        ->and(DB::table('financial_accounts')->where('id', $expensePayment->financial_account_id)->exists())->toBeTrue()
        ->and(DB::table('users')->where('id', $expensePayment->recorded_by)->exists())->toBeTrue();

    expect(DB::select('PRAGMA foreign_key_check'))->toBeEmpty();
});

it('keeps every application table snapshot stable when the core seeder is rerun', function (): void {
    $this->seed(CoreDevelopmentSeeder::class);
    $firstSnapshot = coreApplicationTableSnapshot();

    $this->seed(CoreDevelopmentSeeder::class);
    $secondSnapshot = coreApplicationTableSnapshot();

    expect($secondSnapshot)->toBe($firstSnapshot);
});

it('seeds exam roster examples for eligible, duration-pending, passed, and failed students', function (): void {
    $this->seed(CoreDevelopmentSeeder::class);

    $academics = app(AcademicProgressService::class);
    $eligible = Enrollment::query()->where('enrollment_code', 'DEV-EXAM-ENR-001')->firstOrFail();
    $eligibleStage = $eligible->stageRecords()->whereHas('courseStage', fn ($query) => $query->where('code', 'DEV-ACA-EXAM-STAGE'))->firstOrFail();
    $pending = Enrollment::query()->where('enrollment_code', 'DEV-EXAM-ENR-003')->firstOrFail();
    $pendingStage = $pending->stageRecords()->whereHas('courseStage', fn ($query) => $query->where('code', 'DEV-ACA-EXAM-STAGE'))->firstOrFail();
    $passed = Enrollment::query()->where('enrollment_code', 'DEV-EXAM-ENR-002')->firstOrFail();

    expect($academics->examEligibility($eligible, $eligibleStage)['eligible'])->toBeTrue()
        ->and($academics->examEligibility($pending, $pendingStage)['eligible'])->toBeFalse()
        ->and($pending->course->duration_months)->toBe(5)
        ->and($pending->starts_on->copy()->addMonthsNoOverflow(5)->isFuture())->toBeTrue()
        ->and($academics->certificateEligibility($passed)['eligible'])->toBeTrue()
        ->and($passed->stageRecords()->whereHas('examRecords', fn ($query) => $query->where('result_status', 'passed'))->exists())->toBeTrue()
        ->and($passed->certificates()->where('certificate_number', 'DEV-EXAM-CERT-002')->exists())->toBeTrue()
        ->and(DB::table('certificates')->where('certificate_number', 'DEV-EXAM-CERT-002')->value('student_stage_record_id'))->toBeNull()
        ->and(DB::table('exam_records')->where('roll_number', 'DEV-EXAM-ROLL-005')->where('attempt_number', 1)->where('result_status', 'failed')->exists())->toBeTrue()
        ->and(DB::table('exam_records')->where('roll_number', 'DEV-EXAM-ROLL-005-R1')->where('attempt_number', 2)->where('attempt_status', 'scheduled')->where('result_status', 'pending')->exists())->toBeTrue()
        ->and(DB::table('exam_records')->where('roll_number', 'DEV-EXAM-ROLL-004')->where('result_status', 'failed')->exists())->toBeTrue();
});

/** @return array<string, list<array<string, mixed>>> */
function coreApplicationTableSnapshot(): array
{
    $tables = collect(Schema::getTableListing(null, false))
        ->reject(fn (string $table): bool => $table === 'migrations' || str_starts_with($table, 'sqlite_'))
        ->sort()
        ->values();

    $snapshot = [];
    foreach ($tables as $table) {
        $columns = Schema::getColumnListing($table);
        $orderColumns = in_array('id', $columns, true)
            ? ['id']
            : array_slice($columns, 0, 2);

        $query = DB::table($table);
        foreach ($orderColumns as $column) {
            $query->orderBy($column);
        }

        $snapshot[$table] = $query->get()->map(fn (object $row): array => (array) $row)->all();
    }

    return $snapshot;
}
