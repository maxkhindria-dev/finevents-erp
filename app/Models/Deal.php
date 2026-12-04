<?php

namespace App\Models;

use App\Access\HasVisibilityRules;
use App\Access\ScopedToViewer;
use App\Audit\Audited;
use App\Enums\Classification;
use Database\Factories\DealFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A sales opportunity with a client (CRM). Its money (value, margin) is kept
 * apart in DealFinancial, in the sensitive database.
 *
 * @property int $id
 * @property int $client_id
 * @property string $title
 * @property int $deal_stage_id
 * @property int|null $owner_person_id
 * @property int|null $project_id
 * @property Carbon|null $expected_on
 * @property string|null $next_step
 * @property Carbon|null $next_step_on
 * @property Classification $classification
 * @property int|null $created_by
 */
class Deal extends Model implements HasVisibilityRules
{
    use Audited;

    /** @use HasFactory<DealFactory> */
    use HasFactory;

    use ScopedToViewer;

    /** @var list<string> */
    protected $fillable = ['title', 'deal_stage_id', 'owner_person_id', 'project_id', 'expected_on', 'next_step', 'next_step_on'];

    /** @var array<string, mixed> */
    protected $attributes = ['classification' => 'restricted'];

    protected function casts(): array
    {
        return [
            'classification' => Classification::class,
            'expected_on' => 'date',
            'next_step_on' => 'date',
        ];
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<DealStage, $this> */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(DealStage::class, 'deal_stage_id');
    }

    /** @return BelongsTo<Person, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'owner_person_id');
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** Whoever can see the client can see its deals (the money is filtered separately). */
    public function applyVisibility(Builder $query, Person $viewer): void
    {
        $query->whereIn($this->qualifyColumn('client_id'), Client::query()->select('clients.id'));
    }
}
