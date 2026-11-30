<?php

namespace App\Policies;

use App\Models\Passkey;
use App\Models\Person;
use Illuminate\Support\Facades\DB;

class PasskeyPolicy
{
    public function view(Person $viewer, Passkey $passkey): bool
    {
        return $viewer->id === $passkey->person_id;
    }

    /** People may remove their own keys, but leadership must always keep at least one. */
    public function delete(Person $viewer, Passkey $passkey): bool
    {
        if ($viewer->id !== $passkey->person_id) {
            return false;
        }

        return ! $viewer->requiresPasskey()
            || DB::table('passkeys')->where('person_id', $viewer->id)->count() > 1;
    }
}
