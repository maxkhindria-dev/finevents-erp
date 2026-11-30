<?php

namespace App\Work;

use App\Models\Entity;
use Illuminate\Support\Facades\DB;

/**
 * Project codes like FR-2026-014: entity, year, then a number that counts up
 * per entity and year. The code goes on invoices, POs and Drive folders.
 */
class ProjectCodes
{
    public function next(Entity $entity, ?int $year = null): string
    {
        $year ??= (int) now()->format('Y');
        $prefix = $entity->code.'-'.$year.'-';

        // Read directly (not through record filters) so numbers never repeat,
        // even for projects the current person can't see.
        $last = DB::table('projects')->where('code', 'like', $prefix.'%')->orderByDesc('code')->value('code');
        $number = $last === null ? 1 : ((int) substr((string) $last, strlen($prefix))) + 1;

        return $prefix.str_pad((string) $number, 3, '0', STR_PAD_LEFT);
    }
}
