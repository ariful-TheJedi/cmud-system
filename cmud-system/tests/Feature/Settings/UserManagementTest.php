<?php

use App\Models\Institute\Branch;
use App\Models\Security\AuditLog;
use App\Models\Security\Permission;
use App\Models\Security\User;
use App\Modules\UserAccessControl\Services\UserAccessControl\AccessCatalogService;
use App\Modules\UserAccessControl\Services\UserAccessControl\UserAccessService;
use App\Modules\UserAccessControl\Services\UserAccessControl\UserManagementService;
use Database\Seeders\Security\PermissionSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    // Run the real access migrations on an isolated connection, never the configured dev database.
    config(['database.default' => 'user_access_test', 'database.connections.user_access_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true]]);
    (require database_path('migrations/2026_11_03_000003_create_user_access_foundation_tables.php'))->up();
    Schema::table('users', function (Blueprint $table): void {
        $table->unsignedBigInteger('branch_id')->nullable();
        $table->string('photo_path')->nullable();
    });
    Schema::create('branches', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('code')->unique();
        $table->boolean('is_active')->default(true);
        $table->timestamps();
    });
    Schema::create('stuff', function (Blueprint $table): void {
        $table->id();
        $table->string('full_name');
        $table->string('email')->nullable();
        $table->string('stuff_code');
        $table->unsignedBigInteger('user_id')->nullable();
        $table->timestamps();
    });
    foreach (['2026_12_05_000000_add_multi_branch_access_to_users.php', '2026_12_05_000001_move_permissions_to_users.php', '2026_12_05_000002_populate_permission_catalog.php', '2026_12_08_000000_register_enrollment_delete_permission.php', '2026_12_08_000001_register_finance_report_permissions.php'] as $migration) {
        (require database_path('migrations/'.$migration))->up();
    }
    foreach (['2026_12_25_000002_add_missing_documented_permissions.php', '2026_12_26_000001_register_class_room_permissions.php', '2026_12_27_000002_register_certificate_template_permissions.php', '2026_12_27_000005_register_certificate_print_permission.php'] as $migration) {
        (require database_path('migrations/'.$migration))->up();
    }
    (new PermissionSeeder)->run();
    Notification::fake();
    $this->admin = User::query()->create(['name' => 'Access Administrator', 'email' => 'admin@example.test', 'password' => 'test-password', 'is_active' => true, 'is_super_admin' => true]);
    $this->target = User::query()->create(['name' => 'Amina Rahman', 'email' => 'amina@example.test', 'phone' => '01700000001', 'photo_path' => 'avatars/amina.jpg', 'password' => 'original-password', 'is_active' => true, 'is_super_admin' => false]);
    $this->target->forceFill(['photo_path' => 'avatars/amina.jpg'])->save();
    $this->branch = Branch::query()->create(['name' => 'Dhaka', 'code' => 'DHK', 'is_active' => true]);
    $this->secondBranch = Branch::query()->create(['name' => 'Sylhet', 'code' => 'SYL', 'is_active' => true]);
});

afterEach(function (): void {
    AuditLog::flushEventListeners();
    DB::purge('user_access_test');
});

function userAccessPayload(User $target, array $overrides = []): array
{
    return array_replace(['designation' => null, 'branch_access_mode' => 'assigned', 'branch_ids' => [], 'permission_keys' => [], 'access_version' => app(UserAccessService::class)->details($target)['access_version']], $overrides);
}

it('requires authentication for the entire user management surface', function (): void {
    foreach (['/users', '/users/access-catalog', '/users/branches', '/users/eligible-employees', '/users/'.$this->target->id.'/access', '/users/'.$this->target->id.'/access-history'] as $path) {
        $this->getJson('/api/v1'.$path)->assertUnauthorized();
    }
    $this->postJson('/api/v1/users', [])->assertUnauthorized();
    $this->postJson('/api/v1/users/from-employee', [])->assertUnauthorized();
    $this->putJson('/api/v1/users/'.$this->target->id.'/access', [])->assertUnauthorized();
});

it('denies regular users and inactive super admins', function (): void {
    $this->actingAs($this->target)->getJson('/api/v1/users')->assertForbidden();
    $this->putJson('/api/v1/users/'.$this->target->id.'/access', [])->assertForbidden();
    $this->admin->update(['is_active' => false]);
    $this->actingAs($this->admin)->getJson('/api/v1/users/access-catalog')->assertForbidden();
    $this->postJson('/api/v1/users', [])->assertForbidden();
    $this->putJson('/api/v1/users/'.$this->target->id.'/password', [])->assertForbidden();
});

it('allows an active super admin to assign a replacement password without storing it in the audit trail', function (): void {
    $password = 'Replacement-password-456!';
    $this->actingAs($this->admin)->putJson('/api/v1/users/'.$this->target->id.'/password', [
        'password' => $password,
        'password_confirmation' => $password,
    ])->assertOk()->assertJsonPath('message', 'A new password has been assigned.')->assertJsonMissingPath('password');

    $this->target->refresh();
    expect(Hash::check($password, $this->target->password))->toBeTrue();
    $this->assertDatabaseHas('audit_logs', ['subject_id' => $this->target->id, 'actor_user_id' => $this->admin->id, 'action' => 'user_access.password_reset']);
    $log = AuditLog::query()->where('action', 'user_access.password_reset')->firstOrFail();
    expect(json_encode([$log->old_values, $log->new_values], JSON_THROW_ON_ERROR))->not->toContain($password);
});

it('validates password confirmation and prevents changing a super admin password from user control', function (): void {
    $this->actingAs($this->admin)->putJson('/api/v1/users/'.$this->target->id.'/password', [
        'password' => 'Replacement-password-456!',
        'password_confirmation' => 'different-password',
    ])->assertUnprocessable()->assertJsonValidationErrors('password');

    $superAdmin = User::query()->create(['name' => 'Second Admin', 'email' => 'second-admin@example.test', 'password' => 'initial-password', 'is_active' => true, 'is_super_admin' => true]);
    $password = 'Replacement-password-456!';
    $this->putJson('/api/v1/users/'.$superAdmin->id.'/password', [
        'password' => $password,
        'password_confirmation' => $password,
    ])->assertForbidden();
});

it('returns the database-backed hierarchy with all documented permissions exactly once', function (): void {
    $count = count(app(AccessCatalogService::class)->managedKeys());
    $response = $this->actingAs($this->admin)->getJson('/api/v1/users/access-catalog')->assertOk()->assertJsonCount($count, 'data.permissions')->assertJsonCount(0, 'data.missing_permission_keys');
    $keys = collect($response->json('data.modules'))->flatten(1)->flatMap(fn (array $page) => collect($page['categories'])->pluck('keys')->flatten())->all();
    $enrollmentPage = collect($response->json('data.modules.academy'))->firstWhere('id', 'enrollments');
    $revenuePage = collect($response->json('data.modules.finance'))->firstWhere('id', 'revenue');
    $expenditurePage = collect($response->json('data.modules.finance'))->firstWhere('id', 'expenditure');
    expect(count(array_unique($keys)))->toBe($count)
        ->and($enrollmentPage['path'])->toBe('/academy/manage/enrollments')
        ->and($enrollmentPage['accessKeys'])->toBe(['academy.enrollment_management.view'])
        ->and($revenuePage['accessKeys'])->toBe(['finance.revenue.view'])
        ->and($expenditurePage['accessKeys'])->toBe(['finance.expenditure.view']);
    $this->assertDatabaseCount('user_permissions', 0);
});

it('marks a page unavailable when its required catalog permission has not been registered', function (): void {
    Permission::query()->where('name', 'academy.courses.view')->delete();
    $response = $this->actingAs($this->admin)->getJson('/api/v1/users/access-catalog')->assertOk();
    $course = collect($response->json('data.modules.academy'))->firstWhere('id', 'courses');
    expect($course['accessKeys'])->toBe([])->and($response->json('data.missing_permission_keys'))->toContain('academy.courses.view');
});

it('creates a regular account with an assigned password and no access', function (): void {
    $password = 'Assigned-password-123!';
    $response = $this->actingAs($this->admin)->postJson('/api/v1/users', [
        'name' => ' New User ', 'email' => 'NEW@example.test',
        'password' => $password, 'password_confirmation' => $password,
    ])->assertCreated()
        ->assertJsonPath('data.name', 'New User')->assertJsonPath('data.email', 'new@example.test')->assertJsonPath('data.designation', null)->assertJsonPath('data.branch_access_mode', 'assigned')
        ->assertJsonCount(0, 'data.branch_ids')->assertJsonCount(0, 'data.permission_keys')->assertJsonPath('data.is_super_admin', false)
        ->assertJsonMissingPath('data.password')->assertJsonMissingPath('data.remember_token');
    $user = User::query()->findOrFail($response->json('data.id'));
    expect($user->branch_id)->toBeNull()->and($user->email_verified_at)->toBeNull()->and(Hash::check($password, $user->password))->toBeTrue();
    Notification::assertNothingSent();
    $this->assertDatabaseHas('audit_logs', ['subject_id' => $user->id, 'actor_user_id' => $this->admin->id, 'action' => 'user_access.created']);
});

it('creates an employee account with an assigned password and sends no email', function (): void {
    $stuffId = DB::table('stuff')->insertGetId(['full_name' => 'Employee Account', 'email' => 'employee@example.test', 'stuff_code' => 'EMP-002']);
    $password = 'Assigned-password-123!';
    $response = $this->actingAs($this->admin)->postJson('/api/v1/users/from-employee', [
        'stuff_id' => $stuffId, 'password' => $password, 'password_confirmation' => $password,
    ])->assertCreated()->assertJsonMissingPath('password_setup_sent');
    $user = User::query()->findOrFail($response->json('data.id'));
    expect(Hash::check($password, $user->password))->toBeTrue();
    Notification::assertNothingSent();
});

it('requires password confirmation when creating a standalone account', function (): void {
    $this->actingAs($this->admin)->postJson('/api/v1/users', [
        'name' => 'Password Setup', 'email' => 'setup@example.test',
        'password' => 'Assigned-password-123!', 'password_confirmation' => 'different-password',
    ])->assertUnprocessable()->assertJsonValidationErrors('password');
    $this->assertDatabaseMissing('users', ['email' => 'setup@example.test']);
});

it('rejects duplicate emails and creation-time access or privilege injection', function (): void {
    $password = 'Assigned-password-123!';
    $this->actingAs($this->admin)->postJson('/api/v1/users', ['name' => 'Duplicate', 'email' => 'AMINA@example.test', 'password' => $password, 'password_confirmation' => $password])->assertUnprocessable()->assertJsonValidationErrors('email');
    $this->postJson('/api/v1/users', ['name' => 'Injection', 'email' => 'inject@example.test', 'password' => $password, 'password_confirmation' => $password, 'is_super_admin' => true, 'branch_ids' => [$this->branch->id], 'permission_keys' => ['academy.courses.view']])->assertUnprocessable()->assertJsonValidationErrors(['is_super_admin', 'branch_ids', 'permission_keys']);
    $this->assertDatabaseMissing('users', ['email' => 'inject@example.test']);
});

it('provisions employee identity without inheriting designation or branch access', function (): void {
    $id = DB::table('stuff')->insertGetId(['full_name' => 'Employee Account', 'email' => 'employee@example.test', 'stuff_code' => 'EMP-001']);
    $password = 'Assigned-password-123!';
    $response = $this->actingAs($this->admin)->postJson('/api/v1/users/from-employee', [
        'stuff_id' => $id, 'password' => $password, 'password_confirmation' => $password,
    ])->assertCreated()->assertJsonCount(0, 'data.branch_ids')->assertJsonCount(0, 'data.permission_keys')->assertJsonPath('data.designation', null);
    $this->assertDatabaseHas('stuff', ['id' => $id, 'user_id' => $response->json('data.id')]);
    $this->postJson('/api/v1/users/from-employee', ['stuff_id' => $id, 'password' => $password, 'password_confirmation' => $password])->assertUnprocessable();
});

it('assigns access atomically and persists a safe before-and-after audit trail', function (): void {
    $originalPassword = $this->target->password;
    $payload = userAccessPayload($this->target, ['designation' => 'Coordinator', 'branch_ids' => [$this->branch->id, $this->secondBranch->id], 'permission_keys' => ['academy.courses.view', 'academy.courses.update']]);
    $response = $this->actingAs($this->admin)->putJson('/api/v1/users/'.$this->target->id.'/access', $payload)->assertOk()->assertJsonPath('data.designation', 'Coordinator')->assertJsonCount(2, 'data.branch_ids')->assertJsonCount(2, 'data.permission_keys');
    expect($response->json('data.access_version'))->not->toBe($payload['access_version']);
    $target = $this->target->fresh();
    expect($target->name)->toBe('Amina Rahman')->and($target->photo_path)->toBe('avatars/amina.jpg')->and($target->password)->toBe($originalPassword)->and($target->branch_id)->toBeNull();
    $this->assertDatabaseCount('user_permissions', 2);
    $this->assertDatabaseCount('user_branches', 2);
    $audit = AuditLog::query()->where('action', 'user_access.updated')->firstOrFail();
    expect($audit->old_values['permissions'])->toBe([])->and(count($audit->new_values['permissions']))->toBe(2)->and(array_key_exists('password', $audit->new_values))->toBeFalse();
});

it('allows removing every managed grant and leaving a user awaiting setup', function (): void {
    $this->target->permissions()->sync(Permission::query()->where('name', 'academy.courses.view')->pluck('id'));
    $this->target->branches()->sync([$this->branch->id]);
    $this->actingAs($this->admin)->putJson('/api/v1/users/'.$this->target->id.'/access', userAccessPayload($this->target))->assertOk()->assertJsonCount(0, 'data.permission_keys')->assertJsonCount(0, 'data.branch_ids');
});

it('normalizes all-branch mode without granting extra actions', function (): void {
    $this->target->branches()->sync([$this->branch->id]);
    $this->actingAs($this->admin)->putJson('/api/v1/users/'.$this->target->id.'/access', userAccessPayload($this->target, ['branch_access_mode' => 'all', 'branch_ids' => [$this->branch->id], 'permission_keys' => ['academy.courses.view']]))->assertOk()->assertJsonCount(0, 'data.branch_ids')->assertJsonCount(1, 'data.permission_keys');
});

it('rejects unknown keys and action grants without page-opening requirements', function (): void {
    $this->actingAs($this->admin)->putJson('/api/v1/users/'.$this->target->id.'/access', userAccessPayload($this->target, ['permission_keys' => ['academy.courses.export']]))->assertUnprocessable()->assertJsonValidationErrors('permission_keys');
    $this->putJson('/api/v1/users/'.$this->target->id.'/access', userAccessPayload($this->target, ['permission_keys' => ['academy.courses.update']]))->assertUnprocessable()->assertJsonValidationErrors('permission_keys');
    $this->assertDatabaseCount('user_permissions', 0);
});

it('does not accept a matching permission from the wrong authentication guard', function (): void {
    Permission::query()->where('name', 'academy.courses.view')->update(['guard_name' => 'api']);
    $this->actingAs($this->admin)->putJson('/api/v1/users/'.$this->target->id.'/access', userAccessPayload($this->target, ['permission_keys' => ['academy.courses.view']]))->assertUnprocessable();
});

it('preserves and reports pre-existing grants outside this module catalog', function (): void {
    $permission = Permission::query()->create(['name' => 'legacy.report.view', 'guard_name' => 'api', 'label' => 'Legacy report']);
    $this->target->permissions()->attach($permission->id);
    $this->actingAs($this->admin)->putJson('/api/v1/users/'.$this->target->id.'/access', userAccessPayload($this->target))->assertOk()->assertJsonPath('data.unmanaged_permissions.0.key', 'legacy.report.view');
    $this->assertDatabaseHas('user_permissions', ['user_id' => $this->target->id, 'permission_id' => $permission->id]);
});

it('rejects personal profile changes through access management', function (string $field, mixed $value): void {
    $this->actingAs($this->admin)->putJson('/api/v1/users/'.$this->target->id.'/access', userAccessPayload($this->target, [$field => $value]))->assertUnprocessable()->assertJsonValidationErrors($field);
    expect($this->target->fresh()->name)->toBe('Amina Rahman');
    $this->assertDatabaseCount('audit_logs', 0);
})->with([['name', 'Changed Name'], ['email', 'changed@example.test'], ['phone', '01900000001'], ['photo_path', 'changed.jpg'], ['password', 'changed-password'], ['is_super_admin', true], ['is_active', false], ['branch_id', 1]]);

it('protects super-admin accounts from the regular-user editor', function (): void {
    $this->actingAs($this->admin)->getJson('/api/v1/users/'.$this->admin->id.'/access')->assertForbidden();
    $this->putJson('/api/v1/users/'.$this->admin->id.'/access', userAccessPayload($this->admin))->assertForbidden();
});

it('rejects missing full-replacement arrays and duplicate or nonexistent selections', function (): void {
    $payload = userAccessPayload($this->target);
    unset($payload['branch_ids'], $payload['permission_keys']);
    $this->actingAs($this->admin)->putJson('/api/v1/users/'.$this->target->id.'/access', $payload)->assertUnprocessable()->assertJsonValidationErrors(['branch_ids', 'permission_keys']);
    $this->putJson('/api/v1/users/'.$this->target->id.'/access', userAccessPayload($this->target, ['branch_ids' => [99999]]))->assertUnprocessable()->assertJsonValidationErrors('branch_ids.0');
    $this->putJson('/api/v1/users/'.$this->target->id.'/access', userAccessPayload($this->target, ['permission_keys' => ['academy.courses.view', 'academy.courses.view']]))->assertUnprocessable();
});

it('permits removing inactive branches but prevents assigning them to a new user', function (): void {
    $this->branch->update(['is_active' => false]);
    $this->actingAs($this->admin)->putJson('/api/v1/users/'.$this->target->id.'/access', userAccessPayload($this->target, ['branch_ids' => [$this->branch->id]]))->assertUnprocessable()->assertJsonValidationErrors('branch_ids');
    $this->target->branches()->sync([$this->branch->id]);
    $this->putJson('/api/v1/users/'.$this->target->id.'/access', userAccessPayload($this->target))->assertOk()->assertJsonCount(0, 'data.branch_ids');
});

it('rejects stale access writes without overwriting the newer assignment', function (): void {
    $payload = userAccessPayload($this->target, ['designation' => 'Older edit']);
    $this->target->update(['designation' => 'Newer edit']);
    $this->actingAs($this->admin)->putJson('/api/v1/users/'.$this->target->id.'/access', $payload)->assertConflict();
    expect($this->target->fresh()->designation)->toBe('Newer edit');
});

it('does not add misleading audit entries for an unchanged access configuration', function (): void {
    $payload = userAccessPayload($this->target);
    $this->actingAs($this->admin)->putJson('/api/v1/users/'.$this->target->id.'/access', $payload)->assertOk()->assertJsonPath('data.access_version', $payload['access_version']);
    $this->assertDatabaseCount('audit_logs', 0);
});

it('rolls back all assignments when audit persistence fails', function (): void {
    $payload = userAccessPayload($this->target, ['designation' => 'Coordinator', 'branch_ids' => [$this->branch->id], 'permission_keys' => ['academy.courses.view']]);
    AuditLog::creating(function (): void {
        throw new RuntimeException('Audit write failed');
    });
    expect(fn () => app(UserAccessService::class)->update($this->admin, $this->target, $payload, []))->toThrow(RuntimeException::class);
    expect($this->target->fresh()->designation)->toBeNull();
    $this->assertDatabaseCount('user_permissions', 0);
    $this->assertDatabaseCount('user_branches', 0);
});

it('supports paginated search and setup filters without exposing authentication secrets', function (): void {
    $this->actingAs($this->admin)->getJson('/api/v1/users?search=Amina&per_page=1')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.name', 'Amina Rahman')->assertJsonMissingPath('data.0.password');
    $this->getJson('/api/v1/users?filter=setup')->assertOk()->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/users?per_page=1000')->assertUnprocessable();
    $this->getJson('/api/v1/users?search=%27%20OR%201%3D1')->assertOk()->assertJsonCount(0, 'data');
});

it('returns actor-attributed paginated history only for the selected target', function (): void {
    $this->actingAs($this->admin)->putJson('/api/v1/users/'.$this->target->id.'/access', userAccessPayload($this->target, ['designation' => 'Coordinator']))->assertOk();
    $this->getJson('/api/v1/users/'.$this->target->id.'/access-history?per_page=1')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.actor.name', 'Access Administrator')->assertJsonPath('data.0.new_values.designation', 'Coordinator')->assertJsonMissingPath('data.0.new_values.password');
});

it('retains no broad administrator profile-update endpoint', function (): void {
    $response = $this->actingAs($this->admin)->putJson('/api/v1/users/'.$this->target->id, ['name' => 'Changed Name']);
    expect($response->status())->toBeIn([404, 405]);
    expect($this->target->fresh()->name)->toBe('Amina Rahman');
});

it('returns a useful setup error when access migrations are pending', function (): void {
    Schema::drop('user_permissions');
    $this->actingAs($this->admin)->getJson('/api/v1/users/access-catalog')->assertStatus(503)->assertJsonPath('message', 'User access setup is incomplete. Apply the pending user-access migrations before using this module.');
});

it('rejects actions on a page without configured opening permissions', function (): void {
    $index = collect(config('user-access.academy.pages'))->search(fn (array $page): bool => $page['id'] === 'courses');
    config(['user-access.academy.pages.'.$index.'.access_keys' => []]);
    $this->actingAs($this->admin)
        ->putJson('/api/v1/users/'.$this->target->id.'/access', userAccessPayload($this->target, ['permission_keys' => ['academy.courses.view', 'academy.courses.update']]))
        ->assertUnprocessable()->assertJsonValidationErrors('permission_keys');
    $this->assertDatabaseCount('user_permissions', 0);
});

it('rejects keyed permission objects and duplicate or keyed branch selections', function (): void {
    $this->actingAs($this->admin);
    $this->putJson('/api/v1/users/'.$this->target->id.'/access', userAccessPayload($this->target, ['permission_keys' => ['grant' => 'academy.courses.view']]))
        ->assertUnprocessable()->assertJsonValidationErrors('permission_keys');
    $this->putJson('/api/v1/users/'.$this->target->id.'/access', userAccessPayload($this->target, ['branch_ids' => ['primary' => $this->branch->id]]))
        ->assertUnprocessable()->assertJsonValidationErrors('branch_ids');
    $this->putJson('/api/v1/users/'.$this->target->id.'/access', userAccessPayload($this->target, ['branch_ids' => [$this->branch->id, $this->branch->id]]))
        ->assertUnprocessable()->assertJsonValidationErrors('branch_ids.0');
    $this->assertDatabaseCount('user_permissions', 0);
    $this->assertDatabaseCount('user_branches', 0);
});

it('reloads saved and reassigned access from fresh API requests', function (): void {
    $url = '/api/v1/users/'.$this->target->id.'/access';
    $this->actingAs($this->admin);
    $version = $this->getJson($url)->assertOk()->json('data.access_version');
    $this->putJson($url, [
        'designation' => 'Academic coordinator', 'branch_access_mode' => 'assigned',
        'branch_ids' => [$this->branch->id], 'permission_keys' => ['academy.courses.view', 'academy.courses.update'],
        'access_version' => $version,
    ])->assertOk();
    $stored = $this->getJson($url)->assertOk()
        ->assertJsonPath('data.designation', 'Academic coordinator')
        ->assertJsonPath('data.branch_ids', [$this->branch->id])
        ->assertJsonPath('data.permission_keys', ['academy.courses.update', 'academy.courses.view']);
    $this->putJson($url, [
        'designation' => 'Branch coordinator', 'branch_access_mode' => 'assigned',
        'branch_ids' => [$this->secondBranch->id], 'permission_keys' => ['academy.students.view'],
        'access_version' => $stored->json('data.access_version'),
    ])->assertOk();
    $this->getJson($url)->assertOk()
        ->assertJsonPath('data.designation', 'Branch coordinator')
        ->assertJsonPath('data.branch_ids', [$this->secondBranch->id])
        ->assertJsonPath('data.permission_keys', ['academy.students.view'])
        ->assertJsonPath('data.name', 'Amina Rahman');
    $this->getJson('/api/v1/users?search=amina@example.test')->assertOk()->assertJsonPath('data.0.permissions_count', 1);
    $this->assertDatabaseCount('audit_logs', 2);
});

it('clears designation and all managed assignments without changing identity', function (): void {
    $this->target->forceFill(['designation' => 'Manager', 'branch_access_mode' => 'all'])->save();
    $this->target->permissions()->sync(Permission::query()->where('guard_name', 'web')->where('name', 'academy.courses.view')->pluck('id'));
    $this->actingAs($this->admin)->putJson('/api/v1/users/'.$this->target->id.'/access', userAccessPayload($this->target))->assertOk();
    $this->getJson('/api/v1/users/'.$this->target->id.'/access')->assertOk()
        ->assertJsonPath('data.designation', null)->assertJsonPath('data.branch_access_mode', 'assigned')
        ->assertJsonCount(0, 'data.branch_ids')->assertJsonCount(0, 'data.permission_keys')
        ->assertJsonPath('data.name', 'Amina Rahman')->assertJsonPath('data.email', 'amina@example.test');
});

it('rolls back account creation when the required audit write fails', function (): void {
    AuditLog::creating(function (): void {
        throw new RuntimeException('Creation audit failed');
    });
    expect(fn () => app(UserManagementService::class)->createStandalone($this->admin, ['name' => 'Rollback User', 'email' => 'rollback@example.test', 'password' => 'Assigned-password-123!'], []))
        ->toThrow(RuntimeException::class);
    $this->assertDatabaseMissing('users', ['email' => 'rollback@example.test']);
    $this->assertDatabaseCount('audit_logs', 0);
    Notification::assertNothingSent();
});
