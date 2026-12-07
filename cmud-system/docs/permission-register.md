# Registering and implementing a permission

This guide explains how to add a permission to CMUD and connect it to backend authorization, user assignment, branch access, and the UI.

The example is **Export students**, with the proposed key `academy.students.export`. This is an example feature; writing this guide does not register the permission or implement an export endpoint.

## 1. Understand the current implementation

| Component               | Current state                                                                                                                                       |
| ----------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| Permission catalog      | [PermissionList.md](PermissionList.md) documents 95 proposed permissions.                                                                           |
| Catalog migration       | `database/migrations/2026_12_05_000002_populate_permission_catalog.php` inserts the initial catalog.                                                |
| User assignment         | `User::permissions()` uses the `user_permissions` pivot table.                                                                                      |
| Branch assignment       | `User::branches()` uses `user_branches`; `branch_access_mode` distinguishes selected branches from all branches.                                    |
| Legacy branch logic     | Several services still check `users.branch_id`; these need conversion to the new branch rules.                                                      |
| Authorization           | Central permission Gates and consistent branch enforcement still need implementation. A catalog entry alone does not protect a route.               |
| User access editor      | `resources/js/pages/settings/user-control/index.tsx` is the single access UI at `/settings/user-control` and uses the APIs for its directory, catalog, branches, history, creation, and updates. The old Experimental URLs redirect to it. |
| User-management backend | Active-super-admin-only APIs create accounts with a validated initial password and no access grants, then update access through a dedicated endpoint. Personal profile fields are prohibited from access updates. |

Check the target database with `php artisan migrate:status`; do not assume a migration has run because its file exists.

### Implemented management API

All paths are under `/api/v1`; all management requests require an active super-admin session. Mutations use the existing session/CSRF setup.

| Method | Path                           | Purpose                                                                        |
| ------ | ------------------------------ | ------------------------------------------------------------------------------ |
| GET    | `/users`                       | Paginated directory; `search`, `filter=all/setup/inactive`, `page`, `per_page` |
| POST   | `/users`                       | Create from name/email/password; no access grants are assigned                  |
| POST   | `/users/from-employee`         | Create from `stuff_id` and an assigned password; no access grants are assigned  |
| GET    | `/users/access-catalog`        | Registered permissions, page mappings, and branch options                      |
| GET    | `/users/{user}/access`         | Display details, current grants, and access version                            |
| PUT    | `/users/{user}/access`         | Replace managed access using the version returned by GET                       |
| GET    | `/users/{user}/access-history` | Paginated before/after audit history                                           |

Access updates require `designation`, `branch_access_mode`, `branch_ids`, `permission_keys`, and `access_version`. Empty arrays are valid; missing arrays are rejected. The access version is an opaque snapshot fingerprint, not a new database column. A stale edit receives HTTP 409, and the administrator must reload before saving.

Existing grants outside this release-controlled catalog are exposed as `unmanaged_permissions` and retained during saves. They cannot be silently added or removed through this catalog. Map them explicitly before managing them here. Wrong-guard and unknown permissions cannot be newly assigned.

The existing `/users/branches` and `/users/eligible-employees` routes remain protected. Employee provisioning accepts `stuff_id` plus a confirmed initial password and does not inherit employee designation, branch assignments, or permissions.

Both account-creation routes store the validated initial password through the model's hashing cast and do not send email. The password is never included in API responses or audit snapshots. Email delivery can be added as a separate onboarding step later.

### Intended access-management rules

- Create an account first, with no permissions automatically assigned.
- Branch assignment happens afterward. Account creation accepts name and email, with no designation, branch, or permission grants.
- The super admin assigns designation, action permissions, and branch access.
- The super admin cannot edit another user's personal profile, including name, email, photo, phone, or password, through access management.
- Users manage their own permitted profile fields through a separate self-service endpoint.
- Designation is a job title, not an authorization role. Changing it grants no permissions.
- An active account with no permissions has no permission-controlled access. No assigned branches means no branch-owned data when branch mode is `assigned`.

The User Access Control module implements the management rules above. Permission checks and multi-branch query enforcement across Academy, Finance, and Institute remain a separate rollout. Saving access alone does not protect those business endpoints.

## 2. Define the action before creating its key

Use a stable key:

```text
module.resource.action

academy.students.export
```

Use lowercase names and underscores, consistent with the existing catalog. Some existing resources have extra levels, such as `institute.inventory.stocks.create`.

Before registering the example, define:

| Question                                | Example decision                                                                                       |
| --------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| What does it allow?                     | Export a limited set of student fields.                                                                |
| Is there already a matching permission? | `academy.students.view` allows viewing; exporting is a separate action.                                |
| Does it require another permission?     | This example requires export permission only. Add an explicit view check if the product requires both. |
| Which records are included?             | Students whose `admission_branch_id` is accessible to the actor.                                       |
| Which fields are included?              | Explicitly approved export columns; do not serialize the complete model.                               |
| What is excluded?                       | Exporting payments, staff identity documents, or students outside the allowed branches.                |

Do not infer permission inheritance from names. `create`, `update`, `view`, and `export` are separate grants unless an explicit rule says otherwise.

If an export includes enrollment or finance data, define and enforce that data's permission and branch rules too. Student admission branch is not a universal scope for related records.

## 3. Register the permission with a new data migration

Create a new migration with a timestamp after the existing access migrations:

```powershell
php artisan make:migration add_student_export_permission
```

Example migration body:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Keep this historical permission definition independent of application code.
        DB::table('permissions')->insertOrIgnore([
            'name' => 'academy.students.export',
            'guard_name' => 'web',
            'label' => 'Export students',
            'description' => 'Export student records within the assigned branch scope.',
            'permission_group_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Retain the permission because deleting it would cascade-delete user grants.
    }
};
```

Why this follows the existing migration pattern:

- `(name, guard_name)` is unique. `insertOrIgnore` preserves an existing row and its metadata on a duplicate key.
- The application uses the `web` session guard, including the relevant JSON API routes.
- `permission_group_id` is a retained legacy column; the new design assigns permissions directly to users.
- The migration contains a frozen definition. It does not read a changing document, frontend JSON file, model constant, or seeder.
- It registers the permission without granting it to existing regular users.
- Rollback deliberately retains authorization data. Reverting the feature code will not remove its stored grants.

Do not edit a previously applied catalog migration to add a new key. Deployments that already ran it would never receive that change. Use a new migration for a permission addition, rename, or retirement, with an explicit plan for preserving existing grants.

Keep permission keys controlled by application releases. The access-management screen assigns existing keys; it should not allow arbitrary key creation or renaming.

## 4. Implement central action authorization

Use Laravel Gates for consistent permission checks. The following is **proposed code**, not an existing helper in this repository.

In `app/Providers/AppServiceProvider.php`, import:

```php
use App\Models\Security\User;
use Illuminate\Support\Facades\Gate;
```

Add this definition inside the existing `boot()` method, preserving its current setup:

```php
Gate::define('academy.students.export', function (User $user): bool {
    // Inactive users cannot perform this action, including inactive super admins.
    if (! $user->is_active) {
        return false;
    }

    // Super-admin bypass is deliberately limited to this action permission.
    return $user->is_super_admin
        || $user->permissions()
            ->where('name', 'academy.students.export')
            ->where('guard_name', 'web')
            ->exists();
});
```

Apply the same rule to other registered action keys. As the catalog grows, move repeated checks to a shared authorization service and maintain an explicit list of Gate definitions. Avoid querying the permissions table during provider boot: CLI commands and migrations must also boot when access tables are not ready.

Do not install an unrestricted `Gate::before` callback that returns `true` for every super admin. That could bypass policies prohibiting changes to another user's personal profile. Define the bypass only for the action permissions where it is intended.

Likewise, all-branch access is not a super-admin flag and must not bypass permission checks. Unknown permission keys should remain denied.

For bulk checks, such as preparing frontend capabilities, load the actor's grants once per request. Keep any persistent permission cache correctly invalidated on changes; a revoked permission must not continue working from stale cache data.

## 5. Protect every backend entry point

For the proposed export route, add the route to the Academy module using its controller namespace conventions:

```php
// Illustrative controller: create and import StudentExportController for the feature.
Route::get('students/export', [StudentExportController::class, 'index'])
    ->middleware(['web', 'auth', 'can:academy.students.export'])
    ->name('students.export');
```

The root API file already loads the Academy module under `/api/v1`. Register this static route **before** `students/{studentCode}` so `export` is not treated as a student code.

The responsibilities are separate:

| Layer                                 | Responsibility                                                     |
| ------------------------------------- | ------------------------------------------------------------------ |
| `web` middleware                      | Session and CSRF handling for the current authentication approach. |
| `auth` middleware                     | Require an authenticated actor.                                    |
| Gate / `can` middleware               | Require permission for the action and reject inactive actors.      |
| Policy and query scope                | Restrict the records and branches the actor can access.            |
| Request validation and domain service | Validate inputs and enforce business rules.                        |

Protect aliases, web mutation routes, downloads, and background entry points too. Hiding a React button does not authorize a request. Internal service calls must pass an actor or use an explicitly designed trusted system path; a missing actor must not silently bypass access checks.

For an export that creates a file or a job, use a CSRF-protected mutation endpoint when appropriate. Recheck access when the job executes and when the file is downloaded, and restrict the download to its intended user. Decide how revocation affects previously generated files.

## 6. Enforce branch access on the data

Permission answers **what** the user may do. Branch access answers **which records** they may act on.

For the example student-only export, a proposed query is:

```php
use App\Models\Academy\Student;
use App\Models\Security\User;
use Illuminate\Support\Facades\Gate;

// The authenticated actor must be supplied by the controller or service caller.
Gate::forUser($actor)->authorize('academy.students.export');

$query = Student::query();

if (! $actor->is_super_admin && $actor->branch_access_mode !== 'all') {
    // An empty assignment set matches no students, rather than exposing all students.
    $allowedBranchIds = $actor->branches()->pluck('branches.id');
    $query->whereIn('admission_branch_id', $allowedBranchIds);
}

$students = $query->get([
    'id',
    'student_code',
    'full_name',
    'admission_branch_id',
]);
```

The Gate must run before the query: its inactive-account check applies before either global scope or selected-branch scope is considered. The example assumes a validated branch mode of `assigned` or `all`; reject invalid modes when writing user access.

Centralize this logic in a reusable branch-access service when implementing the feature. Do not copy slightly different checks across controllers.

Additional branch rules:

- Scope lists, counts, summaries, search, form choices, exports, and individual lookups consistently.
- For an individual record, use the scoped query before `firstOrFail()` or apply an equivalent policy. Do not fetch unrestricted data and return it before checking authorization.
- If a caller selects a branch filter, intersect it with permitted branches or reject an inaccessible branch. Never let that filter replace the actor's scope.
- For create/update, check the submitted branch and the existing record's branch.
- For transfers, check both source and destination branches.
- Use the actual resource relationship: enrollments use `branch_id`; students use `admission_branch_id`; other resources may inherit scope through a related record.
- Define shared/institute-wide resource rules explicitly. A null branch is not automatically public access.
- Replace legacy single-branch checks in `RequireBillingBranch` and affected services as part of the multi-branch rollout. `users.branch_id` must not remain the authorization source after that rollout.

Use [PermissionList.md](PermissionList.md) for the branch relationship mapping across modules.

## 7. Assign permissions through a dedicated access endpoint

The dedicated endpoint is implemented at `PUT /api/v1/users/{user}/access` in `app/Modules/UserAccessControl`. `RequireAccessAdministrator` middleware restricts management to active super admins; `UserAccessService` protects super-admin targets and writes access transactionally. The former broad administrator profile-update route has been removed.

The current implementation uses explicit middleware and service checks. An equivalent Gate, if the authorization layer is later consolidated, would be:

```php
Gate::define('users.manage-access', function (User $actor, User $target): bool {
    // Managing another super admin is outside the regular-user access workflow.
    return $actor->is_active
        && $actor->is_super_admin
        && ! $target->is_super_admin;
});
```

This is a proposed code-defined administrative ability, not one of the current 95 assignable catalog permissions. Keeping it separate prevents ordinary users from granting themselves administrative authority. Add delegated administration only through a separately designed permission and escalation policy.

Protect the proposed access endpoint with authentication and this Gate. Its dedicated FormRequest should allow only:

| Field                | Validation / behavior                                                                                 |
| -------------------- | ----------------------------------------------------------------------------------------------------- |
| `designation`        | Nullable string, maximum 100 characters, matching current schema.                                     |
| `permission_keys` | Required array of distinct registered keys in the `web` guard and backend page catalog. Empty removes all managed grants. |
| `branch_access_mode` | Required; one of `assigned`, `all`.                                                                   |
| `branch_ids`         | Required array; integer elements; distinct; each branch exists and meets the branch-selection rules.  |

For `assigned`, an empty branch array may represent a user awaiting access assignment; branch queries must return no records. For `all`, normalize the selected branch IDs to an empty array and clearly explain that future branches are included. Keep these rules consistent across the request, service, and UI.

Explicitly prohibit personal fields in this endpoint, including `name`, `email`, `phone`, `photo_path`, `password`, and password confirmation. Also prohibit `is_super_admin`, `is_active`, and legacy `branch_id`. Status changes, if introduced, need a separate explicit capability and workflow.

After authorization and validation, the service should:

1. Start a database transaction and lock/reload the target user.
2. Reconfirm that the target is eligible for regular-user access changes.
3. Capture the old designation, permissions, and branch assignments.
4. Update only designation and branch mode through an explicit field allowlist.
5. Resolve the validated permission keys to IDs, then call `$target->permissions()->sync($resolvedPermissionIds)` while retaining explicitly reported unmanaged grants.
6. Call `$target->branches()->sync($validatedBranchIds)`.
7. Write the old and new values to the existing `audit_logs` structure, identifying the actor and target.
8. Commit, invalidate any relevant caches, and return the refreshed access state.

Never pass `$request->all()` into a model update. Do not rely on `fillable` as the access-management boundary: the current User model permits fields this endpoint must reject. Decide how concurrent administrators' edits are handled; a version check can prevent silently overwriting a newer access configuration.

Creating an account remains separate from assignment. Do not copy permissions from the creator, job title, or another account by default.

## 8. Show the permission in the real UI

The access editor at `/settings/user-control` loads its catalog from `GET /api/v1/users/access-catalog`. Registered database keys and labels are grouped by `config/user-access.php`. Add a new permission to its page category in that configuration as well as registering it through a migration. Add it to `access_keys` only when it is required to open the page.

For the example:

```text
Academy
  Students
    [ ] Export students
```

The actor's frontend capabilities should come from the same authorization rules as the backend, through Inertia shared props or an authenticated capability endpoint. An active super admin may have action access without a `user_permissions` row, so a frontend based only on pivot rows would give incorrect results.

- Show an export action only when its effective capability allows it.
- Handle a backend denial if permissions change while the page is open.
- Keep branch selection separate from action permission selection.
- Keep name, photo, and other personal profile fields read-only in the super-admin access editor.
- A new catalog entry appears as an unchecked option; regular users receive no automatic grant.

The old `resources/js/pages/experimental/permission-catalog.json` fixture is not used by User Control. The page reads the registered catalog from the API, which is built from `config/user-access.php` and database permissions.

## 9. Test the complete behavior

Use Pest with a separate test database. Cover these outcomes before deploying a permission-controlled action:

| Scenario                                           | Expected result                                                                        |
| -------------------------------------------------- | -------------------------------------------------------------------------------------- |
| Migration on a clean access schema                 | Permission inserted with the correct key, label, and guard.                            |
| Migration applied twice                            | No duplicate; existing metadata and user grants preserved.                             |
| Migration rollback                                 | Retention behavior matches the documented migration policy.                            |
| Guest calls the action                             | Authentication fails; JSON clients receive the appropriate unauthenticated response.   |
| Active regular user without permission             | Denied.                                                                                |
| User has similarly named or wrong-guard permission | Denied.                                                                                |
| Active user has permission and an allowed branch   | Allowed, subject to business validation.                                               |
| User requests an unassigned branch                 | No inaccessible records returned; an explicit unauthorized branch request is rejected. |
| Assigned mode has no branches                      | No branch-owned records returned.                                                      |
| All-branch user lacks the action permission        | Denied.                                                                                |
| Inactive user or inactive super admin              | Denied.                                                                                |
| Active super admin calls the action                | Allowed under the explicitly defined bypass.                                           |
| Permission or branch is revoked                    | Next request reflects the change, including cached or queued paths.                    |
| Regular user calls access management               | Denied.                                                                                |
| Super admin updates designation/access             | Only permitted fields change; an audit record is written.                              |
| Super admin submits personal profile fields        | Request rejected; the target's personal data is unchanged.                             |
| New account created                                | No automatic permission or branch grants.                                              |

Test list queries as well as single-record endpoints. Include aliases, alternate routes, counts, exports, and transfers where applicable. Reuse the repository's isolated database testing patterns rather than running destructive resets against the configured development database.

### Keep historical and cumulative catalog tests separate

The existing `tests/Feature/Database/PermissionCatalogMigrationTest.php` compares the initial migration's output to the current `PermissionList.md`. Once a later migration adds a key to that document, this exact comparison will become outdated.

When adding the first follow-up permission migration:

- Keep a frozen expected list for the initial migration test.
- Add focused tests for the new migration.
- Add a cumulative test that applies the catalog migrations in order and compares their combined result with the current documented catalog.

Do not change the initial migration merely to make a historical test match new documentation.

## 10. Document and deploy

For every new permission:

1. Add the key and its meaning to [PermissionList.md](PermissionList.md), including its branch scope and any required companion permissions.
2. Add the new data migration and its tests.
3. Implement and test the Gate, entry-point protection, branch scope, and business validation.
4. Update the assignment UI and feature capabilities.
5. Deploy through the project's normal release process; apply the additive migration before enabling the feature.
6. Verify migration status and the registered permission in the target environment.
7. Have the super admin assign it to the intended regular users.
8. Verify both an authorized request and a denied request.

Typical commands, using the real generated migration filename and test paths:

```powershell
php artisan migrate:status
php artisan test --filter=StudentExportPermission
php artisan migrate --pretend --path=database/migrations/<new-migration-file>.php
php artisan migrate --path=database/migrations/<new-migration-file>.php
```

The example test name is a placeholder for tests created with the feature. A migration preview is a review aid, not a replacement for execution tests. Apply required foundation migrations first; use the deployment's normal complete migration sequence when multiple dependent changes are pending.

Registration is complete only when the permission exists, the backend enforces it, branch access is respected, the super admin can assign it, and tests demonstrate both allowed and denied behavior.
