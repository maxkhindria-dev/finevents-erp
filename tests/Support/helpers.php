<?php

use App\Models\Person;
use Tests\Support\AccessWorld;
use Tests\TestCase;

/** Signed in as someone from the test company, second factor checked N minutes ago. */
function loginAs(AccessWorld $world, string $name, TestCase $test, int $mfaMinutesAgo = 0): Person
{
    $person = $world->person($name);
    $test->actingAs($person)->withSession([
        'signed_in_at' => now()->getTimestamp(),
        'mfa_verified_at' => now()->subMinutes($mfaMinutesAgo)->getTimestamp(),
    ]);

    return $person;
}
