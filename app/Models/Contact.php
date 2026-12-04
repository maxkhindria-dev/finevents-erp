<?php

namespace App\Models;

use App\Access\HasVisibilityRules;
use App\Access\ScopedToViewer;
use App\Audit\Audited;
use App\Enums\Classification;
use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person at a client company (CRM). Classified "restricted": it is client data.
 *
 * @property int $id
 * @property int $client_id
 * @property string $full_name
 * @property string|null $job_title
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $linkedin_url
 * @property string|null $notes
 * @property int|null $owner_person_id
 * @property string $source
 * @property bool $opted_out
 * @property Classification $classification
 * @property int|null $created_by
 */
class Contact extends Model implements HasVisibilityRules
{
    use Audited;

    /** @use HasFactory<ContactFactory> */
    use HasFactory;

    use ScopedToViewer;

    /** @var list<string> */
    protected $fillable = ['full_name', 'job_title', 'email', 'phone', 'linkedin_url', 'notes', 'owner_person_id', 'opted_out'];

    /** @var array<string, mixed> */
    protected $attributes = ['classification' => 'restricted', 'source' => 'manual', 'opted_out' => false];

    protected function casts(): array
    {
        return ['classification' => Classification::class, 'opted_out' => 'boolean'];
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<Person, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'owner_person_id');
    }

    /** Whoever can see the client can see its contacts. */
    public function applyVisibility(Builder $query, Person $viewer): void
    {
        $query->whereIn($this->qualifyColumn('client_id'), Client::query()->select('clients.id'));
    }
}
