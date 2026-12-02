<?php

namespace App\Models;

use App\Access\HasVisibilityRules;
use App\Access\ScopedToViewer;
use App\Audit\Audited;
use App\Database\SensitiveDatabase;
use App\Enums\Classification;
use App\Enums\SensitiveField;
use Database\Factories\ProjectFinancialFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sensitive project money (budget), kept apart from the project and
 * encrypted at field level. Needs a "deal values" grant for the project's entity.
 *
 * @property int $id
 * @property int $project_id
 * @property string|null $budget
 * @property Classification $classification
 * @property int|null $created_by
 */
class ProjectFinancial extends Model implements HasVisibilityRules
{
    use Audited;

    /** @use HasFactory<ProjectFinancialFactory> */
    use HasFactory;

    use ScopedToViewer;

    /** @var list<string> */
    protected $fillable = ['project_id', 'budget'];

    /**
     * Sensitive tables live in their own database, reached through their own
     * login, on staging and production (layer 3). Locally and in ordinary
     * tests this is the default connection.
     */
    public function getConnectionName(): ?string
    {
        return SensitiveDatabase::connection() ?? parent::getConnectionName();
    }

    /** @var array<string, mixed> */
    protected $attributes = ['classification' => 'restricted'];

    protected function casts(): array
    {
        return [
            'budget' => 'encrypted',
            'classification' => Classification::class,
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * The viewer must see the project AND hold the deal-values permission for
     * its entity. The projects are looked up first through the app's own
     * database (with the viewer's record filter), because the sensitive
     * database can't see the main one.
     */
    public function applyVisibility(Builder $query, Person $viewer): void
    {
        $allowedEntities = $viewer->sensitiveEntityIds(SensitiveField::DealValues);
        $projectIds = Project::query()->whereIn('entity_id', $allowedEntities)->toBase()->pluck('id')->all();

        $query->whereIn('project_id', $projectIds);
    }
}
