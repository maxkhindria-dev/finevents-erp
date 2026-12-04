<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Person;
use App\People\Names;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** CRM contacts. Every list and lookup only returns what the viewer may see. */
class ContactController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? null;

        return view('crm.contacts.index', [
            'contacts' => Contact::query()->with('client')
                ->when($search, fn ($q, $term) => $q->where(fn ($w) => $w
                    ->where('full_name', 'like', '%'.$term.'%')
                    ->orWhere('email', 'like', '%'.$term.'%')
                    ->orWhereIn('client_id', Client::query()->where('name', 'like', '%'.$term.'%')->select('clients.id'))))
                ->orderBy('full_name')->paginate(50)->withQueryString(),
            'search' => $search,
            'canCreate' => $this->clientsForNew()->isNotEmpty(),
        ]);
    }

    public function create(Request $request): View
    {
        $clients = $this->clientsForNew();
        abort_if($clients->isEmpty(), 403);

        return view('crm.contacts.form', [
            'contact' => new Contact,
            'clients' => $clients,
            'selectedClient' => (int) $request->query('client', '0'),
            'people' => $this->people(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, withClient: true);
        $client = Client::query()->findOrFail((int) $data['client_id']);   // 404 if hidden
        Gate::authorize('create', [Contact::class, $client]);

        $contact = new Contact;
        $contact->forceFill(['client_id' => $client->id, 'source' => 'manual'] + $this->details($data))->save();

        return redirect()->route('contacts.show', $contact)->with('status', "{$contact->full_name} added.");
    }

    public function show(Contact $contact): View
    {
        return view('crm.contacts.show', [
            'contact' => $contact->load('client'),
            'names' => Names::for([$contact->owner_person_id]),
            'duplicates' => $contact->email === null ? collect() : Contact::query()
                ->where('email', $contact->email)->whereKeyNot($contact->id)->with('client')->get(),
            'deals' => Deal::query()->where('client_id', $contact->client_id)->with('stage')->orderByDesc('updated_at')->limit(10)->get(),
        ]);
    }

    public function edit(Contact $contact): View
    {
        return view('crm.contacts.form', [
            'contact' => $contact,
            'clients' => collect([$contact->client]),
            'selectedClient' => $contact->client_id,
            'people' => $this->people(),
        ]);
    }

    public function update(Request $request, Contact $contact): RedirectResponse
    {
        $contact->forceFill($this->details($this->validated($request, withClient: false)))->save();

        return redirect()->route('contacts.show', $contact)->with('status', 'Contact saved.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $withClient): array
    {
        return $request->validate(array_filter([
            'client_id' => $withClient ? ['required', 'integer'] : null,
            'full_name' => ['required', 'string', 'max:160'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+().\s-]+$/'],
            'linkedin_url' => ['nullable', 'url:https', 'max:255', 'regex:#^https://([a-z]+\.)?linkedin\.com/#i'],
            'owner_person_id' => ['nullable', 'integer'],
            'opted_out' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]), [
            'phone.regex' => 'Use digits, spaces and + ( ) - only.',
            'linkedin_url.regex' => 'Paste a linkedin.com link.',
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function details(array $data): array
    {
        $owner = isset($data['owner_person_id']) && $this->people()->contains('id', (int) $data['owner_person_id'])
            ? (int) $data['owner_person_id'] : null;

        return [
            'full_name' => $data['full_name'],
            'job_title' => $data['job_title'] ?? null,
            'email' => isset($data['email']) ? strtolower((string) $data['email']) : null,
            'phone' => $data['phone'] ?? null,
            'linkedin_url' => $data['linkedin_url'] ?? null,
            'owner_person_id' => $owner,
            'opted_out' => (bool) ($data['opted_out'] ?? false),
            'notes' => $data['notes'] ?? null,
        ];
    }

    /** @return Collection<int, Client> Clients the viewer may add contacts to. */
    private function clientsForNew(): Collection
    {
        return Client::query()->orderBy('name')->get()
            ->filter(fn (Client $c) => Gate::allows('create', [Contact::class, $c]))->values();
    }

    /** @return Collection<int, Person> People the viewer can see, as possible owners. */
    private function people(): Collection
    {
        return Person::query()->where('is_break_glass', false)->orderBy('full_name')->get()
            ->filter(fn (Person $p) => $p->isActive() && ! $p->isFreelancer())->values();
    }
}
