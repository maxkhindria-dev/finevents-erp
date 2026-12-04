<?php

namespace App\Work;

use App\Audit\AuditLogger;
use App\Models\Client;
use App\Models\Project;
use Illuminate\Support\Facades\DB;

/**
 * Who is on a project or client, and who co-owns a client. Each change is
 * written to the audit log, because it is what gives a User access.
 */
class Memberships
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param list<int> $personIds */
    public function setProjectMembers(Project $project, array $personIds): void
    {
        $this->sync('project_members', 'project_id', $project->id, $personIds, 'project', $project->entity_id, 'project.members_changed', 'members');
    }

    /** @param list<int> $personIds */
    public function setClientMembers(Client $client, array $personIds): void
    {
        $this->sync('client_members', 'client_id', $client->id, $personIds, 'client', $client->entity_id, 'client.members_changed', 'members');
    }

    /**
     * Co-owners: like the owner, they always see the client and get its reminders.
     *
     * @param  list<int>  $personIds
     */
    public function setClientCoOwners(Client $client, array $personIds): void
    {
        $this->sync('client_co_owners', 'client_id', $client->id, $personIds, 'client', $client->entity_id, 'client.co_owners_changed', 'co_owners');
    }

    /** @param list<int> $personIds */
    private function sync(string $table, string $column, int $id, array $personIds, string $type, int $entityId, string $action, string $label): void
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
            $this->audit->record($action, $type, $id, $entityId,
                before: [$label => $before], after: [$label => $after]);
        }
    }
}
