<?php

namespace App\Modules\Academy\Certificate\Policies;

use App\Models\Academy\Course;
use App\Models\Security\User;
use App\Modules\Institute\Services\Institute\InstituteProfile;
use App\Support\Access\BranchAccess;

class CertificateTemplatePolicy
{
    public function allows(User $user, string $action): bool
    {
        $key = $action === 'view' ? 'academy.certificates.view' : 'academy.certificate_templates.'.$action;

        return $user->is_active && BranchAccess::ids($user) !== [] && ($user->is_super_admin
            || $user->permissions()->where('guard_name', 'web')->where('name', $key)->exists());
    }

    public function authorize(User $user, string $action, ?Course $course = null): void
    {
        abort_unless($this->allows($user, $action), 403);
        if ($course !== null) {
            // Templates are institute-owned course assets, rather than student branch records.
            abort_unless((int) $course->institute_id === app(InstituteProfile::class)->id(), 404);
        }
    }

    /** @return array<string, bool> */
    public function permissions(User $user): array
    {
        $permissions = [];
        foreach (['upload', 'update', 'replace', 'delete', 'manage_default', 'change_status'] as $action) {
            $permissions['can_'.$action] = $this->allows($user, $action);
        }

        return $permissions;
    }
}
