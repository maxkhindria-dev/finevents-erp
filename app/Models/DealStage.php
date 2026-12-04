<?php

namespace App\Models;

use App\Access\HasVisibilityRules;
use App\Access\ScopedToViewer;
use App\Audit\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A step of the sales pipeline (Lead … Won / Lost). Names only, no client
 * data: everyone signed in may read them. Only leadership may change them.
 *
 * @property int $id
 * @property string $name
 * @property int $position
 * @property bool $is_won
 * @property bool $is_lost
 */
class DealStage extends Model implements HasVisibilityRules
{
    use Audited;
    use ScopedToViewer;

    /** @var list<string> */
    protected $fillable = ['name', 'position', 'is_won', 'is_lost'];

    protected function casts(): array
    {
        return ['is_won' => 'boolean', 'is_lost' => 'boolean'];
    }

    public function recordsCreator(): bool
    {
        return false;
    }

    public function isOpen(): bool
    {
        return ! $this->is_won && ! $this->is_lost;
    }

    /** Every active person signed in sees the stage names (the scope already refuses everyone else). */
    public function applyVisibility(Builder $query, Person $viewer): void {}
}
