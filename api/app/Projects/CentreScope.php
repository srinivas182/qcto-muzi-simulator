<?php

declare(strict_types=1);

namespace App\Projects;

use App\Models\User;

/**
 * U7-2a: which centres a person works in. Provider-wide people (no centre on any role, or allowed to manage
 * projects) see every centre (null); a centre manager sees the centres on their role assignments.
 */
final class CentreScope
{
    /** @return list<string>|null */
    public static function ids(User $user): ?array
    {
        if ($user->hasPermission('projects.manage')) {
            return null;
        }
        $centres = [];
        foreach ($user->roles()->get() as $role) {
            $centre = $role->getRelationValue('pivot')?->centre_id;
            if ($centre === null) {
                return null; // a provider-wide role
            }
            $centres[] = (string) $centre;
        }

        return $centres === [] ? null : array_values(array_unique($centres));
    }
}
