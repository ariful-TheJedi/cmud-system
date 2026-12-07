<?php

namespace App\Modules\UserAccessControl\Services\UserAccessControl;

use App\Models\Security\User;
use Illuminate\Support\Facades\Schema;

/** Resolve page visibility and access from the same catalog used by the access editor. */
class UserPageAccessService
{
    public function __construct(private readonly AccessCatalogService $catalog) {}

    /** @return array<int, string> Allowed Inertia page paths for the signed-in user. */
    public function accessiblePaths(?User $user): array
    {
        if (! $user?->is_active) {
            return [];
        }

        $pages = $this->pages();
        if ($user->is_super_admin) {
            return collect($pages)
                ->pluck('path')
                ->filter(fn ($path): bool => is_string($path) && $path !== '')
                ->unique()
                ->values()
                ->all();
        }

        if (! $this->schemaIsReady()) {
            return [];
        }

        $registered = array_fill_keys($this->catalog->registeredKeys(), true);
        $granted = array_fill_keys(
            $user->permissions()->where('guard_name', 'web')->pluck('name')->all(),
            true,
        );

        return collect($pages)
            ->filter(function (array $page) use ($registered, $granted): bool {
                $required = $page['access_keys'] ?? [];

                return is_string($page['path'] ?? null)
                    && $page['path'] !== ''
                    && $this->hasAllRequiredKeys($required, $registered, $granted);
            })
            ->pluck('path')
            ->unique()
            ->values()
            ->all();
    }

    /** Check the configured opening permissions for one catalog page. */
    public function canOpen(User $user, string $moduleId, string $pageId): bool
    {
        if (! $user->is_active) {
            return false;
        }

        $page = collect(config("user-access.{$moduleId}.pages", []))
            ->firstWhere('id', $pageId);

        if (! is_array($page) || ! is_string($page['path'] ?? null)) {
            return false;
        }

        if ($user->is_super_admin) {
            return true;
        }

        if (! $this->schemaIsReady()) {
            return false;
        }

        $registered = array_fill_keys($this->catalog->registeredKeys(), true);
        $granted = array_fill_keys(
            $user->permissions()->where('guard_name', 'web')->pluck('name')->all(),
            true,
        );

        return $this->hasAllRequiredKeys($page['access_keys'] ?? [], $registered, $granted);
    }

    /** @return array<int, array<string, mixed>> */
    private function pages(): array
    {
        return collect(config('user-access', []))
            ->flatMap(fn (array $module): array => $module['pages'] ?? [])
            ->values()
            ->all();
    }

    /** @param array<int, string> $required
     * @param array<string, bool> $registered
     * @param array<string, bool> $granted
     */
    private function hasAllRequiredKeys(array $required, array $registered, array $granted): bool
    {
        if ($required === []) {
            return false;
        }

        foreach ($required as $key) {
            if (! isset($registered[$key]) || ! isset($granted[$key])) {
                return false;
            }
        }

        return true;
    }

    private function schemaIsReady(): bool
    {
        return Schema::hasTable('permissions') && Schema::hasTable('user_permissions');
    }
}
