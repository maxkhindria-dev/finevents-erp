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
 * A registered passkey or hardware security key. Stores only the public half
 * of the key, which can verify a signature but never create one.
 *
 * @property int $id
 * @property int $person_id
 * @property string $name
 * @property string $credential_id
 * @property string $public_key
 * @property string $user_handle
 * @property int $counter
 * @property list<string>|null $transports
 * @property string|null $aaguid
 * @property bool|null $backup_eligible
 * @property Carbon|null $last_used_at
 * @property Classification $classification
 * @property int|null $created_by
 */
class Passkey extends Model implements HasVisibilityRules
{
    use Audited;
    use ScopedToViewer;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = ['classification' => 'confidential', 'counter' => 0];

    protected function casts(): array
    {
        return [
            'transports' => 'array',
            'backup_eligible' => 'boolean',
            'last_used_at' => 'datetime',
            'classification' => Classification::class,
        ];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** People see only their own keys. */
    public function applyVisibility(Builder $query, Person $viewer): void
    {
        $query->where($this->qualifyColumn('person_id'), $viewer->id);
    }
}
