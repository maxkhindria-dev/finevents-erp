<?php

namespace App\Models;

use App\Access\HasVisibilityRules;
use App\Access\ScopedToViewer;
use App\Audit\Audited;
use App\Enums\Classification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A quarterly access review, signed off by a Super Admin or the Owner, with a
 * frozen snapshot of everyone's access at that moment.
 *
 * @property int $id
 * @property string $period
 * @property int $reviewed_by
 * @property Carbon $signed_at
 * @property string|null $notes
 * @property array<int, array<string, mixed>> $snapshot
 * @property Classification $classification
 * @property int|null $created_by
 */
class AccessReview extends Model implements HasVisibilityRules
{
    use Audited;
    use ScopedToViewer;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = ['classification' => 'confidential'];

    protected function casts(): array
    {
        return [
            'signed_at' => 'datetime',
            'snapshot' => 'array',
            'classification' => Classification::class,
        ];
    }

    /** @return BelongsTo<Person, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'reviewed_by');
    }

    /** Owner and Super Admins only. */
    public function applyVisibility(Builder $query, Person $viewer): void
    {
        if (! $viewer->isLeadership()) {
            $query->whereRaw('1 = 0');
        }
    }

    /** e.g. 2026-Q4 */
    public static function periodFor(Carbon $date): string
    {
        return $date->format('Y').'-Q'.$date->quarter;
    }
}
