<?php

namespace App\Http\Controllers\Work;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Entity;
use App\Models\Person;
use App\Work\Memberships;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ClientController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? null;

        return view('work.clients.index', [
            'clients' => Client::query()->with('entity')->withCount('projects')
                ->when($search, fn ($q, $term) => $q->where('name', 'like', '%'.$term.'%'))
                ->orderBy('name')->paginate(50)->withQueryString(),
            'search' => $search,
            'canCreate' => $this->creatableEntities()->isNotEmpty(),
        ]);
    }

    public function create(): View
    {
        $entities = $this->creatableEntities();
        abort_if($entities->isEmpty(), 403);

        return view('work.clients.form', ['client' => new Client, 'entities' => $entities]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, withEntity: true);
        $entity = Entity::query()->findOrFail((int) $data['entity_id']);
        Gate::authorize('create', [Client::class, $entity]);

        $client = new Client;
        $client->forceFill([
            'entity_id' => $entity->id,
            'name' => $data['name'],
            'sector' => $data['sector'] ?? null,
            'notes' => $data['notes'] ?? null,
            'owner_person_id' => $request->user()?->getAuthIdentifier(),
        ])->save();

        return redirect()->route('clients.show', $client)->with('status', "{$client->name} added.");
    }

    public function show(Client $client): View
    {
        return view('work.clients.show', [
            'client' => $client->load('entity'),
            'projects' => $client->projects()->orderByDesc('starts_on')->get(),  // only projects the viewer may see
            'members' => DB::table('client_members')->join('people', 'people.id', '=', 'client_members.person_id')
                ->where('client_id', $client->id)->orderBy('full_name')->get(['people.id', 'full_name']),
            'candidates' => Gate::allows('update', $client) ? $this->candidates() : collect(),
        ]);
    }

    public function edit(Client $client): View
    {
        return view('work.clients.form', ['client' => $client, 'entities' => collect([$client->entity])]);
    }

    public function update(Request $request, Client $client): RedirectResponse
    {
        $data = $this->validated($request, withEntity: false);
        $client->forceFill(['name' => $data['name'], 'sector' => $data['sector'] ?? null, 'notes' => $data['notes'] ?? null])->save();

        return redirect()->route('clients.show', $client)->with('status', 'Client saved.');
    }

    /** People given access to this client without being on one of its projects. */
    public function setMembers(Request $request, Client $client, Memberships $memberships): RedirectResponse
    {
        $ids = $request->validate(['members' => ['array'], 'members.*' => ['integer']])['members'] ?? [];
        $allowed = $this->candidates()->pluck('id')->all();

        $memberships->setClientMembers($client, array_values(array_intersect(array_map('intval', $ids), $allowed)));

        return back()->with('status', 'Client access saved.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $withEntity): array
    {
        return $request->validate(array_filter([
            'entity_id' => $withEntity ? ['required', 'integer'] : null,
            'name' => ['required', 'string', 'max:160'],
            'sector' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]));
    }

    /** @return Collection<int, Entity> */
    private function creatableEntities()
    {
        return Entity::query()->orderBy('code')->get()->filter(fn (Entity $e) => Gate::allows('create', [Client::class, $e]))->values();
    }

    /**
     * Active people the viewer can see, who could be given access.
     *
     * @return Collection<int, Person>
     */
    private function candidates()
    {
        return Person::query()->where('is_break_glass', false)->orderBy('full_name')->get()
            ->filter(fn (Person $p) => $p->isActive())->values();
    }
}
