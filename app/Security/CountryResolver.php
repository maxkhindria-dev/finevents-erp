<?php

namespace App\Security;

use Illuminate\Http\Request;

/**
 * Works out which country a request comes from, using the two-letter country
 * code our hosting's network edge (e.g. Cloudflare) adds to each request.
 *
 * The header is only trusted when TRUST_COUNTRY_HEADER is switched on for an
 * environment that is reachable only through that edge; otherwise anyone
 * could send a fake country. Unknown, anonymiser (Tor) and invalid values
 * are ignored.
 */
class CountryResolver
{
    public function resolve(?Request $request): ?string
    {
        if ($request === null || ! config('finevents.geo.trust_country_header')) {
            return null;
        }

        $value = strtoupper(trim((string) $request->header((string) config('finevents.geo.country_header'))));

        if (preg_match('/^[A-Z]{2}$/', $value) !== 1 || in_array($value, ['XX', 'T1'], true)) {
            return null;
        }

        return $value;
    }
}
