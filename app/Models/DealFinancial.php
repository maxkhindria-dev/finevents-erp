<?php

namespace App\Models;

use App\Access\HasVisibilityRules;
use App\Access\ScopedToViewer;
use App\Audit\Audited;
use App\Database\SensitiveDatabase;
use App\Enums\Classification;
use Database\Factories\DealFinancialFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A deal's money: value, probability and expected margin. Kept in the
 * sensitive database, value and margin encrypted at field level.
 *
 * Decided 4 Dec 2026: every employee who can see the deal's client sees its
 * value and margin; freelancers never do.
 *
 * @property int $id
 * @property int $deal_id
 * @property string|null $value
 * @property string $currency
 * @property int|null $probability
 * @property string|null $expected_margin
 * @property Classification $classification
 * @property int|null $created_by
 */
class DealFinancial extends Model implements HasVisibilityRules
{
    use Audited;

    /** @use HasFactory<DealFinancialFactory> */
    use HasFactory;

    use ScopedToViewer;

    /** @var list<string> */
    protected $fillable = ['value', 'currency', 'probability', 'expected_margin'];

    /** @var array<string, mixed> */
    protected $attributes = ['classification' => 'restricted', 'currency' => 'EUR'];

    public function getConnectionName(): ?string
    {
        return SensitiveDatabase::connection() ?? parent::getConnectionName();
    }

    protected function casts(): array
    {
        return [
            'value' => 'encrypted',
            'expected_margin' => 'encrypted',
            'probability' => 'integer',
            'classification' => Classification::class,
        ];
    }

    /** @return BelongsTo<Deal, $this> */
    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    /**
     * Employees only, and only for deals they can see. The deals are looked up
     * first through the app's own database (with the viewer's record filter),
     * because the sensitive database can't see the main one.
     */
    public function applyVisibility(Builder $query, Person $viewer): void
    {
        if ($viewer->isFreelancer()) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereIn($this->qualifyColumn('deal_id'), Deal::query()->toBase()->pluck('id')->all());
    }
}
