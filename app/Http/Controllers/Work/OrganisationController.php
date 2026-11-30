<?php

namespace App\Http\Controllers\Work;

use App\Http\Controllers\Controller;
use App\Models\Entity;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The three FinEvents entities and their teams. Settings are leadership-only. */
class OrganisationController extends Controller
{
    public function index(): View
    {
        return view('work.organisation', [
            'entities' => Entity::query()->orderBy('code')->get(),
            'teams' => Team::query()->orderBy('name')->get()->groupBy('entity_id'),
        ]);
    }

    public function updateEntity(Request $request, Entity $entity): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'currency' => ['required', Rule::in(['EUR', 'GBP', 'USD'])],
            'accounting_system' => ['required', Rule::in(['pennylane', 'xero'])],
        ]);

        $entity->forceFill($data)->save();

        return back()->with('status', "{$entity->name} saved.");
    }

    public function storeTeam(Request $request): RedirectResponse
    {
        $data = $request->validate(['entity_id' => ['required', 'integer'], 'name' => ['required', 'string', 'max:80']]);
        $entity = Entity::query()->findOrFail((int) $data['entity_id']);
        Gate::authorize('create', [Team::class, $entity]);

        if (Team::query()->where('entity_id', $entity->id)->where('name', $data['name'])->exists()) {
            return back()->withErrors(['name' => 'That team already exists in this entity.']);
        }

        $team = new Team;
        $team->forceFill(['entity_id' => $entity->id, 'name' => $data['name']])->save();

        return back()->with('status', "Team {$team->name} added to {$entity->name}.");
    }

    public function updateTeam(Request $request, Team $team): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        $team->forceFill(['name' => $data['name']])->save();

        return back()->with('status', 'Team renamed.');
    }
}
