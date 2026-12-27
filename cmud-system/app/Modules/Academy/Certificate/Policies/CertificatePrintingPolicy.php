<?php

namespace App\Modules\Academy\Certificate\Policies;

use App\Models\Security\User;
use App\Support\Access\BranchAccess;

class CertificatePrintingPolicy
{
    public function allows(User $user, string $permission): bool
    {
        return $user->is_active && BranchAccess::ids($user) !== [] && ($user->is_super_admin
            || $user->permissions()->where('guard_name', 'web')->where('name', $permission)->exists());
    }

    public function authorize(User $user, bool $reissue = false): void
    {
        abort_unless($this->allows($user, 'academy.certificates.view') && $this->allows($user, 'academy.certificates.print'), 403);
        if ($reissue) abort_unless($this->allows($user, 'academy.certificate_reissues.issue'), 403);
    }
}
