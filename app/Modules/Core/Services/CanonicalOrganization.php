<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\Organization;

/** Resolve the one operational organization without merging legacy records. */
class CanonicalOrganization
{
    private ?Organization $organization = null;

    public function get(): ?Organization
    {
        if ($this->organization) {
            return $this->organization;
        }
        $configured = config('ohon.organization_id');
        if ($configured) {
            return $this->organization = Organization::whereKey($configured)->where('is_active', true)->first();
        }
        $available = Organization::withTrashed()->limit(2)->get();
        if ($available->count() !== 1 || $available->first()->trashed() || ! $available->first()->is_active) {
            return null;
        }

        return $this->organization = $available->first();
    }
}
