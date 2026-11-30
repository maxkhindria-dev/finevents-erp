<?php

namespace App\Policies;

use App\Models\BreakGlassCredential;
use App\Models\Person;

/** Nobody manages the break-glass credentials in the app; only the setup command does. */
class BreakGlassCredentialPolicy
{
    public function view(Person $viewer, BreakGlassCredential $credential): bool
    {
        return false;
    }

    public function update(Person $viewer, BreakGlassCredential $credential): bool
    {
        return false;
    }

    public function delete(Person $viewer, BreakGlassCredential $credential): bool
    {
        return false;
    }
}
