<?php

namespace App\Http\Controllers\People;

use App\Enums\Role;
use App\Enums\SensitiveField;
use App\Http\Controllers\Controller;
use App\Models\Entity;
use App\Models\Person;
use App\Models\SensitiveGrant;
use App\People\PeopleAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Role, entity access, sensitive permissions, offboarding and second-factor
 * resets. Every action here needs a recent second-factor check (mfa.fresh),
 * is audited, and emails the Owner.
 */
class PersonAccessController extends Controller
{
    public function __construct(private readonly PeopleAdmin $admin) {}

    public function changeRole(Request $request, Person $person): RedirectResponse
    {
        $data = $request->validate(['role' => ['required', Rule::enum(Role::class)]]);
        $role = Role::from($data['role']);

        Gate::authorize('changeRole', [$person, $role]);
        $this->admin->changeRole($person, $role);

        return back()->with('status', "{$person->full_name} is now {$role->label()}.");
    }

    public function setEntities(Request $request, Person $person): RedirectResponse
    {
        $data = $request->validate(['entities' => ['array'], 'entities.*' => ['integer']]);
        $ids = Entity::query()->whereIn('id', $data['entities'] ?? [])->pluck('id')->map(fn ($id) => (int) $id)->all();

        $this->admin->setExtraEntities($person, array_values($ids));

        return back()->with('status', 'Entity access saved.');
    }

    public function grant(Request $request, Person $person): RedirectResponse
    {
        $data = $request->validate([
            'field' => ['required', Rule::enum(SensitiveField::class)],
            'entity_id' => ['required', 'integer'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ]);

        $entity = Entity::query()->findOrFail((int) $data['entity_id']);
        $field = SensitiveField::from($data['field']);

        $this->admin->grantSensitive($person, $field, $entity, isset($data['expires_at']) ? Carbon::parse($data['expires_at'])->endOfDay() : null);

        return back()->with('status', 'Permission granted: '.PeopleAdmin::fieldLabel($field)." for {$entity->name}.");
    }

    public function revoke(Person $person, SensitiveGrant $grant): RedirectResponse
    {
        abort_unless($grant->person_id === $person->id, 404);

        $this->admin->revokeSensitive($person, $grant);

        return back()->with('status', 'Permission removed.');
    }

    public function offboard(Request $request, Person $person): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Tick the box to confirm.']);
        $this->admin->offboard($person);

        return redirect()->route('people.show', $person)
            ->with('status', "{$person->full_name} has been offboarded and signed out everywhere. Now suspend their Google Workspace account too.");
    }

    public function resetSecondFactor(Request $request, Person $person): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Tick the box to confirm.']);
        $this->admin->resetSecondFactor($person);

        return back()->with('status', "{$person->full_name} will set up two-step verification again at their next sign-in.");
    }
}
