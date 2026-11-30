<?php

namespace App\Work;

use App\Audit\AuditLogger;
use App\Models\Client;
use App\Models\Project;
use Illuminate\Support\Facades\DB;

/**
 * Who is on a project or client. Each change is written to the audit log,
 * because membership is what gives a User access to a project or client.
 */
class Memberships
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param list<int> $personIds */
    public function setProjectMembers(Project $project, array $personIds): void
    {
        $this->sync('project_members', 'project_id', $project->id, $personIds, 'project', $project->entity_id);
    }

    /** @param list<int> $personIds */
    public function setClientMembers(Client $client, array $personIds): void
    {
        $this->sync('client_members', 'client_id', $client->id, $personIds, 'client', $client->entity_id);
    }

    /** @param list<int> $personIds */
    private function sync(string $table, string $column, int $id, array $personIds, string $type, int $entityId): void
    {
        $personIds = array_values(array_unique($personIds));
        $before = DB::table($table)->where($column, $id)->pluck('person_id')->map(fn ($p) => (int) $p)->sort()->values()->all();

        DB::transaction(function () use ($table, $column, $id, $personIds): void {
            DB::table($table)->where($column, $id)->whereNotIn('person_id', $personIds)->delete();
            foreach ($personIds as $personId) {
                DB::table($table)->insertOrIgnore([$column => $id, 'person_id' => $personId, 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        $after = DB::table($table)->where($column, $id)->pluck('person_id')->map(fn ($p) => (int) $p)->sort()->values()->all();

        if ($before !== $after) {
            $this->audit->record("{$type}.members_changed", $type, $id, $entityId,
                before: ['members' => $before], after: ['members' => $after]);
        }
    }
}
