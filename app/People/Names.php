<?php

namespace App\People;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Colleagues' names for display ("Owner: Fleur Admin"). Only names: no role,
 * entity, email or anything else, which stay behind the people record filter.
 * The project team list in Phase 1 shows names the same way.
 */
class Names
{
    /**
     * @param  iterable<int|null>  $personIds
     * @return Collection<int, string> person id => full name
     */
    public static function for(iterable $personIds): Collection
    {
        $ids = collect($personIds)->filter()->map(fn ($id) => (int) $id)->unique()->values();

        return $ids->isEmpty()
            ? collect()
            : DB::table('people')->whereIn('id', $ids->all())->pluck('full_name', 'id')->map(fn ($name) => (string) $name);
    }
}
