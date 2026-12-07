<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    // Exercise only this data migration on a dedicated in-memory connection.
    config([
        'database.default' => 'permission_catalog_test',
        'database.connections.permission_catalog_test' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'foreign_key_constraints' => true,
        ],
    ]);

    Schema::create('permissions', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('permission_group_id')->nullable();
        $table->string('name');
        $table->string('guard_name');
        $table->string('label', 150);
        $table->text('description')->nullable();
        $table->timestamps();
        $table->unique(['name', 'guard_name']);
    });

    Schema::create('user_permissions', function (Blueprint $table): void {
        $table->unsignedBigInteger('user_id');
        $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
        $table->primary(['user_id', 'permission_id']);
    });

    $this->migration = require database_path('migrations/2026_12_05_000002_populate_permission_catalog.php');
});

afterEach(function (): void {
    DB::purge('permission_catalog_test');
});

it('registers exactly the documented permissions for the session guard', function (): void {
    $this->migration->up();

    preg_match_all('/`((?:academy|finance|institute)\.[a-z_.]+)`/', file_get_contents(base_path('docs/PermissionList.md')), $matches);
    $documented = array_values(array_unique($matches[1]));
    sort($documented);

    expect(DB::table('permissions')->orderBy('name')->pluck('name')->all())->toBe($documented)
        ->and(DB::table('permissions')->where('guard_name', '<>', 'web')->count())->toBe(0)
        ->and(DB::table('permissions')->whereNotNull('permission_group_id')->count())->toBe(0)
        ->and(DB::table('permissions')->whereNull('created_at')->count())->toBe(0)
        ->and(DB::table('permissions')->where('label', '')->count())->toBe(0)
        ->and(DB::table('user_permissions')->count())->toBe(0);
});

it('preserves existing permissions and assignments when applied repeatedly', function (): void {
    $existing = [
        'name' => 'academy.courses.view',
        'guard_name' => 'web',
        'label' => 'Custom course label',
        'description' => 'Preserve administrator metadata.',
        'created_at' => '2026-01-01 00:00:00',
        'updated_at' => '2026-01-02 00:00:00',
    ];
    $id = DB::table('permissions')->insertGetId($existing);
    DB::table('user_permissions')->insert(['user_id' => 42, 'permission_id' => $id]);
    DB::table('permissions')->insert([
        ...$existing, 'name' => 'custom.reports.view',
    ]);
    DB::table('permissions')->insert([
        ...$existing, 'guard_name' => 'api',
    ]);

    $this->migration->up();
    $snapshot = DB::table('permissions')->orderBy('id')->get()->toArray();
    $this->migration->up();

    expect(DB::table('permissions')->orderBy('id')->get()->toArray())->toEqual($snapshot)
        ->and((array) DB::table('permissions')->find($id))->toMatchArray($existing)
        ->and(DB::table('user_permissions')->where('permission_id', $id)->count())->toBe(1)
        ->and(DB::table('permissions')->where('name', 'custom.reports.view')->count())->toBe(1)
        ->and(DB::table('permissions')->where('name', 'academy.courses.view')->count())->toBe(2);
});

it('retains catalog permissions and later user grants during rollback', function (): void {
    $this->migration->up();
    $id = DB::table('permissions')->where('name', 'finance.student_payments.view')->value('id');
    DB::table('user_permissions')->insert(['user_id' => 42, 'permission_id' => $id]);
    $count = DB::table('permissions')->count();

    $this->migration->down();
    $this->migration->up();

    expect(DB::table('permissions')->count())->toBe($count)
        ->and(DB::table('permissions')->where('id', $id)->exists())->toBeTrue()
        ->and(DB::table('user_permissions')->where('permission_id', $id)->count())->toBe(1);
});
