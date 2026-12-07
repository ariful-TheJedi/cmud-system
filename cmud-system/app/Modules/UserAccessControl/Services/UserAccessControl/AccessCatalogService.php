<?php

namespace App\Modules\UserAccessControl\Services\UserAccessControl;

use App\Models\Institute\Branch;
use App\Models\Security\Permission;
use Illuminate\Validation\ValidationException;

/**
 * Resolve release-controlled page mappings against registered database permissions.
 *
 * @phpstan-type Category array{name: string, keys: array<int, string>}
 * @phpstan-type Page array{id: string, name: string, path?: string, description: string, access_keys: array<int, string>, categories: array<int, Category>, access_note?: string}
 * @phpstan-type Module array{name: string, pages: array<int, Page>}
 */
class AccessCatalogService
{
    /** @return array<string, Module> */
    private function configuration(): array
    {
        return config('user-access', []);
    }

    /** @return array<int, Page> */
    public function pages(): array
    {
        return collect($this->configuration())->flatMap(fn (array $module): array => $module['pages'])->values()->all();
    }

    /** @return array<int, string> */
    public function managedKeys(): array
    {
        return collect($this->pages())->flatMap(fn (array $page) => collect($page['categories'])->pluck('keys')->flatten())->unique()->values()->all();
    }

    /** @return array<int, string> */
    public function registeredKeys(): array
    {
        return Permission::query()->where('guard_name', 'web')->whereIn('name', $this->managedKeys())->orderBy('name')->pluck('name')->all();
    }

    /** @return array<string, mixed> */
    public function catalog(): array
    {
        $permissions = Permission::query()->where('guard_name', 'web')->whereIn('name', $this->managedKeys())->orderBy('name')->get(['name', 'label', 'description']);
        $registered = $permissions->pluck('name')->all();
        $modules = [];

        foreach ($this->configuration() as $id => $module) {
            $pages = [];
            foreach ($module['pages'] as $page) {
                // An incomplete catalog cannot silently turn a restricted page into an unrestricted one.
                $ready = count($page['access_keys']) > 0 && count(array_diff($page['access_keys'], $registered)) === 0;
                $pages[] = [
                    'id' => $page['id'], 'name' => $page['name'],
                    ...isset($page['path']) ? ['path' => $page['path']] : [],
                    'description' => $page['description'],
                    'accessKeys' => $ready ? $page['access_keys'] : [],
                    'categories' => collect($page['categories'])->map(fn (array $category): array => ['name' => $category['name'], 'keys' => array_values(array_intersect($category['keys'], $registered))])->all(),
                    ...isset($page['access_note']) ? ['accessNote' => $page['access_note']] : [],
                ];
            }
            $modules[$id] = $pages;
        }

        return [
            'modules' => $modules,
            'permissions' => $permissions->map(fn (Permission $permission): array => ['key' => $permission->name, 'label' => $permission->label, 'description' => $permission->description])->all(),
            'branches' => Branch::query()->orderBy('name')->get(['id', 'name', 'code', 'is_active'])->toArray(),
            'missing_permission_keys' => array_values(array_diff($this->managedKeys(), $registered)),
        ];
    }

    /**
     * The API validates the same dependencies as the editor, including direct HTTP clients.
     *
     * @param  array<int, string>  $keys
     */
    public function validateSelection(array $keys): void
    {
        if (array_diff($keys, $this->registeredKeys()) !== []) {
            throw ValidationException::withMessages(['permission_keys' => 'Select only registered permissions from the access catalog.']);
        }

        foreach ($this->pages() as $page) {
            $pageKeys = collect($page['categories'])->pluck('keys')->flatten()->all();
            if (array_intersect($keys, $pageKeys) !== [] && $page['access_keys'] === []) {
                throw ValidationException::withMessages(['permission_keys' => 'Page access is not configured for '.$page['name'].'.']);
            }
            if (array_intersect($keys, $pageKeys) !== [] && array_diff($page['access_keys'], $keys) !== []) {
                throw ValidationException::withMessages(['permission_keys' => 'Enable page access before assigning actions for '.$page['name'].'.']);
            }
        }
    }
}
