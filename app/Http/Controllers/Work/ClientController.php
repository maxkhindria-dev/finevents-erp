<?php

namespace App\Http\Controllers\Work;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\DealFinancial;
use App\Models\Entity;
use App\Models\Person;
use App\People\Names;
use App\Work\Memberships;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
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
            'owner_person_id' => $request->user()?->getAuthIdentifier(),
        ] + $this->details($data))->save();

        return redirect()->route('clients.show', $client)->with('status', "{$client->name} added.");
    }

    public function show(Client $client): View
    {
        $deals = $client->deals()->with('stage')->orderByDesc('updated_at')->get();   // only deals the viewer may see
        $coOwnerIds = DB::table('client_co_owners')->where('client_id', $client->id)->pluck('person_id')->map(fn ($id) => (int) $id);

        return view('work.clients.show', [
            'client' => $client->load('entity'),
            'coOwnerIds' => $coOwnerIds,
            'names' => Names::for([...$coOwnerIds->all(), $client->owner_person_id]),
            'contacts' => $client->contacts()->orderBy('full_name')->get(),
            'deals' => $deals,
            // Values only for employees (freelancers get none back from the record filter).
            'values' => DealFinancial::query()->whereIn('deal_id', $deals->pluck('id')->all())->get()->keyBy('deal_id'),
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
        $client->forceFill($this->details($data))->save();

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

    /** The owner and co-owners: they always see the client and get its follow-up reminders. */
    public function setOwners(Request $request, Client $client, Memberships $memberships): RedirectResponse
    {
        $data = $request->validate([
            'owner_person_id' => ['nullable', 'integer'],
            'co_owners' => ['array'],
            'co_owners.*' => ['integer'],
        ]);
        $allowed = $this->candidates()->pluck('id')->all();   // only people the viewer can see

        $owner = isset($data['owner_person_id']) && in_array((int) $data['owner_person_id'], $allowed, true) ? (int) $data['owner_person_id'] : null;
        $client->forceFill(['owner_person_id' => $owner])->save();

        $coOwners = array_values(array_diff(array_intersect(array_map('intval', $data['co_owners'] ?? []), $allowed), [$owner]));
        $memberships->setClientCoOwners($client, $coOwners);

        return back()->with('status', 'Owners saved.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $withEntity): array
    {
        return $request->validate(array_filter([
            'entity_id' => $withEntity ? ['required', 'integer'] : null,
            'name' => ['required', 'string', 'max:160'],
            'sector' => ['nullable', 'string', 'max:80'],
            'status' => ['nullable', Rule::in(Client::STATUSES)],
            'website' => ['nullable', 'url:https,http', 'max:255'],
            'linkedin_url' => ['nullable', 'url:https', 'max:255', 'regex:#^https://([a-z]+\.)?linkedin\.com/#i'],
            'source' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]), ['linkedin_url.regex' => 'Paste a linkedin.com link.']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function details(array $data): array
    {
        return [
            'name' => $data['name'],
            'sector' => $data['sector'] ?? null,
            'status' => $data['status'] ?? 'prospect',
            'website' => $data['website'] ?? null,
            'linkedin_url' => $data['linkedin_url'] ?? null,
            'source' => $data['source'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];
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
