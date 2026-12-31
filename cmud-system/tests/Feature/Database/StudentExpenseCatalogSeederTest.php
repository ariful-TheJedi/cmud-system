<?php

use App\Models\Security\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DummyData\StudentExpenseCatalogSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    expect(config('database.default'))->toBe('sqlite');
    expect(config('database.connections.sqlite.database'))->toBe(':memory:');
    $this->travelTo(CarbonImmutable::parse('2026-12-03 12:00:00', 'Asia/Dhaka'));
    $this->approver = User::query()->create(['name' => 'Development Catalog Approver', 'email' => 'core.operator@example.invalid', 'password' => 'password', 'is_active' => true]);
});

it('seeds a shared catalog visible through the real API without creating bills or payments', function (): void {
    $this->seed(StudentExpenseCatalogSeeder::class);
    $this->assertDatabaseCount('student_expense_types', 6);
    $this->assertDatabaseCount('student_expense_price_versions', 8);
    $this->assertDatabaseCount('student_expenses', 0);
    $this->assertDatabaseCount('student_other_payments', 0);
    $this->assertDatabaseCount('student_tuition_payments', 0);
    expect(DB::table('student_expense_types')->whereNotNull('institute_id')->exists())->toBeFalse();
    expect(DB::table('student_expense_price_versions')->where(fn ($query) => $query->whereNotNull('branch_id')->orWhereNotNull('course_id')->orWhereNotNull('course_stage_id'))->exists())->toBeFalse();
    expect(DB::table('student_expense_price_versions')->where('status', 'approved')->where('approved_by', $this->approver->id)->count())->toBe(7);
    expect(DB::table('student_expense_price_versions')->where('status', 'draft')->whereNull('approved_by')->whereNull('approved_at')->count())->toBe(1);

    $response = $this->actingAs($this->approver)->getJson('/api/v1/academic-expenses')->assertOk()->assertJsonCount(6, 'data');
    $certificate = collect($response->json('data'))->firstWhere('code', 'DEV-EXP-CERT');
    expect($certificate['price_versions'])->toHaveCount(3);
    expect(collect($certificate['price_versions'])->firstWhere('version_number', 2)['amount'])->toBe('600.00');
    expect(collect($response->json('data'))->firstWhere('code', 'DEV-EXP-FILE')['is_active'])->toBeFalse();
    expect(DB::table('student_expense_price_versions')->where('status', 'approved')->whereDate('effective_from', '<=', '2026-12-03')
        ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', '2026-12-03'))
        ->whereIn('student_expense_type_id', DB::table('student_expense_types')->where('is_active', true)->select('id'))->count())->toBe(4);
    expect(DB::table('student_expense_price_versions as a')->join('student_expense_price_versions as b', function ($join): void {
        $join->on('a.student_expense_type_id', '=', 'b.student_expense_type_id')->on('a.id', '<', 'b.id');
    })->where('a.status', 'approved')->where('b.status', 'approved')
        ->where(fn ($query) => $query->whereNull('a.effective_to')->orWhereColumn('a.effective_to', '>=', 'b.effective_from'))
        ->where(fn ($query) => $query->whereNull('b.effective_to')->orWhereColumn('b.effective_to', '>=', 'a.effective_from'))->exists())->toBeFalse();
});

it('preserves all rows on a rerun including manually edited seed values and extra prices', function (): void {
    $this->seed(StudentExpenseCatalogSeeder::class);
    $id = DB::table('student_expense_types')->where('code', 'DEV-EXP-EXAM')->value('id');
    DB::table('student_expense_types')->where('id', $id)->update(['name' => 'Manually renamed examination fee', 'is_active' => false]);
    DB::table('student_expense_price_versions')->where('student_expense_type_id', $id)->update(['amount' => '900.00', 'notes' => 'Manual change']);
    DB::table('student_expense_price_versions')->insert(['student_expense_type_id' => $id, 'version_number' => 2, 'amount' => '1000.00', 'effective_from' => '2027-02-01', 'status' => 'draft', 'notes' => 'Manual draft']);
    $before = [DB::table('student_expense_types')->orderBy('id')->get()->toJson(), DB::table('student_expense_price_versions')->orderBy('id')->get()->toJson()];
    $this->travelTo(CarbonImmutable::parse('2027-02-15 12:00:00', 'Asia/Dhaka'));
    $this->seed(StudentExpenseCatalogSeeder::class);
    expect([DB::table('student_expense_types')->orderBy('id')->get()->toJson(), DB::table('student_expense_price_versions')->orderBy('id')->get()->toJson()])->toBe($before);
});

it('skips a case insensitive code collision without adding prices to an existing manual type', function (): void {
    $id = DB::table('student_expense_types')->insertGetId(['code' => 'dev-exp-cert', 'name' => 'Manual certificate item', 'is_active' => false]);
    $this->seed(StudentExpenseCatalogSeeder::class);
    $this->assertDatabaseHas('student_expense_types', ['id' => $id, 'name' => 'Manual certificate item', 'is_active' => false]);
    expect(DB::table('student_expense_price_versions')->where('student_expense_type_id', $id)->count())->toBe(0);
    $this->assertDatabaseCount('student_expense_types', 6);
    $this->assertDatabaseCount('student_expense_price_versions', 5);
});

it('fails before inserting anything if the active development approver is absent', function (): void {
    $this->approver->update(['is_active' => false]);
    expect(fn () => $this->seed(StudentExpenseCatalogSeeder::class))->toThrow(RuntimeException::class, 'Missing active core.operator@example.invalid');
    $this->assertDatabaseCount('student_expense_types', 0);
    $this->assertDatabaseCount('student_expense_price_versions', 0);
});

it('rejects production seeding without changing any catalog rows', function (): void {
    $this->app->instance('env', 'production');
    try {
        expect(fn () => app(StudentExpenseCatalogSeeder::class)->run())->toThrow(RuntimeException::class, 'local or testing');
        $this->assertDatabaseCount('student_expense_types', 0);
        $this->assertDatabaseCount('student_expense_price_versions', 0);
    } finally {
        $this->app->instance('env', 'testing');
    }
});

it('rolls back the complete seed group if a price insert fails', function (): void {
    // Simulate a storage failure only in the isolated SQLite database.
    DB::statement("CREATE TRIGGER reject_expense_seed_price BEFORE INSERT ON student_expense_price_versions BEGIN SELECT RAISE(ABORT, 'Simulated seed price failure'); END");
    expect(fn () => $this->seed(StudentExpenseCatalogSeeder::class))->toThrow(QueryException::class);
    $this->assertDatabaseCount('student_expense_types', 0);
    $this->assertDatabaseCount('student_expense_price_versions', 0);
});
