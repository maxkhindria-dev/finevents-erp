<?php

namespace App\Models;

use App\Access\HasVisibilityRules;
use App\Access\ScopedToViewer;
use App\Audit\Audited;
use App\Enums\Classification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The sealed break-glass passphrase, stored only as a one-way hash. Nobody can
 * read it through the app, the Owner included; only the system (sign-in check
 * and the setup command) touches it.
 *
 * @property int $id
 * @property int $person_id
 * @property string $passphrase_hash
 * @property Carbon $rotated_at
 * @property Carbon|null $last_used_at
 * @property Classification $classification
 * @property int|null $created_by
 */
class BreakGlassCredential extends Model implements HasVisibilityRules
{
    use Audited;
    use ScopedToViewer;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = ['classification' => 'restricted'];

    /** @var list<string> */
    protected $hidden = ['passphrase_hash'];

    protected function casts(): array
    {
        return [
            'rotated_at' => 'datetime',
            'last_used_at' => 'datetime',
            'classification' => Classification::class,
        ];
    }

    public function applyVisibility(Builder $query, Person $viewer): void
    {
        $query->whereRaw('1 = 0');
    }
}
