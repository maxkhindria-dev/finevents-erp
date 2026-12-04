<?php

namespace App\Models;

use App\Access\HasVisibilityRules;
use App\Access\ScopedToViewer;
use App\Audit\Audited;
use App\Enums\Classification;
use App\Enums\Role;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * A client company. Client data is classified "restricted".
 *
 * @property int $id
 * @property int $entity_id
 * @property string $name
 * @property string|null $sector
 * @property string $status
 * @property string|null $website
 * @property string|null $linkedin_url
 * @property string|null $source
 * @property int|null $owner_person_id
 * @property string|null $notes
 * @property Classification $classification
 * @property int|null $created_by
 */
class Client extends Model implements HasVisibilityRules
{
    use Audited;

    /** @use HasFactory<ClientFactory> */
    use HasFactory;

    use ScopedToViewer;

    /** @var list<string> */
    protected $fillable = ['entity_id', 'name', 'sector', 'status', 'website', 'linkedin_url', 'source', 'owner_person_id', 'notes'];

    /** prospect → client → former */
    public const STATUSES = ['prospect', 'client', 'former'];

    /** @var array<string, mixed> */
    protected $attributes = ['classification' => 'restricted', 'status' => 'prospect'];

    protected function casts(): array
    {
        return ['classification' => Classification::class];
    }

    /** @return BelongsTo<Entity, $this> */
    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    /** @return HasMany<Project, $this> */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /** @return BelongsToMany<Person, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(Person::class, 'client_members')->withTimestamps();
    }

    /** @return BelongsTo<Person, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'owner_person_id');
    }

    /** @return BelongsToMany<Person, $this> */
    public function coOwners(): BelongsToMany
    {
        return $this->belongsToMany(Person::class, 'client_co_owners')->withTimestamps();
    }

    /** @return HasMany<Contact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    /** @return HasMany<Deal, $this> */
    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    /**
     * Leadership: all clients. Admins: clients in their entities.
     * Everyone: clients they own or co-own, and clients they are a member of,
     * directly or through a project.
     */
    public function applyVisibility(Builder $query, Person $viewer): void
    {
        if ($viewer->isLeadership()) {
            return;
        }

        $id = $this->qualifyColumn('id');

        $query->where(function (Builder $q) use ($viewer, $id) {
            if ($viewer->role === Role::Admin) {
                $q->whereIn($this->qualifyColumn('entity_id'), $viewer->visibleEntityIds());
            }

            $q->orWhere($this->qualifyColumn('owner_person_id'), $viewer->id);

            $q->orWhereExists(fn (QueryBuilder $sub) => $sub->from('client_co_owners')
                ->whereColumn('client_co_owners.client_id', $id)
                ->where('client_co_owners.person_id', $viewer->id));

            $q->orWhereExists(fn (QueryBuilder $sub) => $sub->from('client_members')
                ->whereColumn('client_members.client_id', $id)
                ->where('client_members.person_id', $viewer->id));

            $q->orWhereExists(fn (QueryBuilder $sub) => $sub->from('project_members')
                ->join('projects as member_projects', 'member_projects.id', '=', 'project_members.project_id')
                ->whereColumn('member_projects.client_id', $id)
                ->where('project_members.person_id', $viewer->id));
        });
    }
}
