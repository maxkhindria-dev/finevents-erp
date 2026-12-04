<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Deal;
use App\Models\DealFinancial;
use App\Models\DealStage;
use App\Models\Person;
use App\Models\Project;
use App\People\Names;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * CRM deals. The deal itself follows its client; its money (value,
 * probability, margin) lives in DealFinancial, in the sensitive database,
 * and is shown and saved only for employees (decided 4 Dec 2026).
 */
class DealController extends Controller
{
    public const CURRENCIES = ['EUR', 'GBP', 'USD'];

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'stage' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $deals = Deal::query()->with(['client', 'stage'])
            ->when($filters['stage'] ?? null, fn ($q, $stage) => $q->where('deal_stage_id', $stage))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('title', 'like', '%'.$term.'%')
                ->orWhereIn('client_id', Client::query()->where('name', 'like', '%'.$term.'%')->select('clients.id'))))
            ->orderByDesc('updated_at')->paginate(50)->withQueryString();

        return view('crm.deals.index', [
            'deals' => $deals,
            'values' => $this->valuesFor($deals->getCollection()),
            'names' => Names::for($deals->getCollection()->pluck('owner_person_id')),
            'stages' => DealStage::query()->orderBy('position')->get(),
            'filters' => $filters,
            'canCreate' => $this->clientsForNew()->isNotEmpty(),
        ]);
    }

    public function create(Request $request): View
    {
        $clients = $this->clientsForNew();
        abort_if($clients->isEmpty(), 403);

        return view('crm.deals.form', $this->formData(new Deal, $clients, (int) $request->query('client', '0')) + [
            'financial' => null,
            'canEditMoney' => true,   // only employees can create deals (DealPolicy)
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, withClient: true);
        $client = Client::query()->findOrFail((int) $data['client_id']);   // 404 if hidden
        Gate::authorize('create', [Deal::class, $client]);

        $deal = DB::transaction(function () use ($client, $data, $request): Deal {
            $deal = new Deal;
            $deal->forceFill(['client_id' => $client->id, 'owner_person_id' => $request->user()?->getAuthIdentifier()] + $this->details($data, $client))->save();
            if ($request->has('currency')) {   // the money fields were on the form
                $this->saveMoney($deal, null, $data);
            }

            return $deal;
        });

        return redirect()->route('deals.show', $deal)->with('status', "Deal \"{$deal->title}\" added.");
    }

    public function show(Deal $deal): View
    {
        return view('crm.deals.show', [
            'deal' => $deal->load(['client', 'stage', 'project']),
            'names' => Names::for([$deal->owner_person_id]),
            'financial' => DealFinancial::query()->where('deal_id', $deal->id)->first(),   // none for freelancers
            'contacts' => $deal->client?->contacts()->orderBy('full_name')->get() ?? collect(),
        ]);
    }

    public function edit(Deal $deal): View
    {
        $financial = DealFinancial::query()->where('deal_id', $deal->id)->first();

        $clients = $deal->client === null ? collect() : collect([$deal->client]);

        return view('crm.deals.form', $this->formData($deal, $clients, $deal->client_id) + [
            'financial' => $financial,
            'canEditMoney' => Gate::allows('update', $financial ?? $this->newFinancial($deal)),
        ]);
    }

    public function update(Request $request, Deal $deal): RedirectResponse
    {
        $data = $this->validated($request, withClient: false);
        $client = Client::query()->findOrFail($deal->client_id);

        DB::transaction(function () use ($deal, $data, $client, $request): void {
            $deal->forceFill($this->details($data, $client) + ['owner_person_id' => $this->owner($data) ?? $deal->owner_person_id])->save();
            if ($request->has('currency')) {   // the money fields were on the form
                $this->saveMoney($deal, DealFinancial::query()->where('deal_id', $deal->id)->first(), $data);
            }
        });

        return redirect()->route('deals.show', $deal)->with('status', 'Deal saved.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $withClient): array
    {
        return $request->validate(array_filter([
            'client_id' => $withClient ? ['required', 'integer'] : null,
            'title' => ['required', 'string', 'max:160'],
            'deal_stage_id' => ['required', 'integer', Rule::exists('deal_stages', 'id')],
            'owner_person_id' => ['nullable', 'integer'],
            'project_id' => ['nullable', 'integer'],
            'expected_on' => ['nullable', 'date'],
            'next_step' => ['nullable', 'string', 'max:190'],
            'next_step_on' => ['nullable', 'date'],
            'value' => ['nullable', 'numeric', 'min:0', 'max:1000000000', 'decimal:0,2'],
            'currency' => ['nullable', Rule::in(self::CURRENCIES)],
            'probability' => ['nullable', 'integer', 'min:0', 'max:100'],
            'expected_margin' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,1'],
        ]));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function details(array $data, Client $client): array
    {
        // Only a project of the same client that the viewer can see.
        $project = isset($data['project_id'])
            ? Project::query()->where('client_id', $client->id)->whereKey((int) $data['project_id'])->value('id')
            : null;

        return [
            'title' => $data['title'],
            'deal_stage_id' => (int) $data['deal_stage_id'],
            'project_id' => $project,
            'expected_on' => $data['expected_on'] ?? null,
            'next_step' => $data['next_step'] ?? null,
            'next_step_on' => $data['next_step_on'] ?? null,
        ];
    }

    /** @param array<string, mixed> $data */
    private function owner(array $data): ?int
    {
        return isset($data['owner_person_id']) && $this->people()->contains('id', (int) $data['owner_person_id'])
            ? (int) $data['owner_person_id'] : null;
    }

    /**
     * Saves the money only if a figure was given and the viewer may change it.
     *
     * @param  array<string, mixed>  $data
     */
    private function saveMoney(Deal $deal, ?DealFinancial $financial, array $data): void
    {
        $given = array_filter([
            'value' => $data['value'] ?? null,
            'probability' => $data['probability'] ?? null,
            'expected_margin' => $data['expected_margin'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        if ($given === [] && $financial === null) {
            return;
        }

        $financial ??= $this->newFinancial($deal);
        Gate::authorize('update', $financial);

        $financial->forceFill([
            'deal_id' => $deal->id,
            'value' => isset($given['value']) ? number_format((float) $given['value'], 2, '.', '') : null,
            'currency' => $data['currency'] ?? 'EUR',
            'probability' => isset($given['probability']) ? (int) $given['probability'] : null,
            'expected_margin' => isset($given['expected_margin']) ? number_format((float) $given['expected_margin'], 1, '.', '') : null,
        ])->save();
    }

    private function newFinancial(Deal $deal): DealFinancial
    {
        return (new DealFinancial)->forceFill(['deal_id' => $deal->id]);
    }

    /**
     * @param  Collection<int, Deal>  $deals
     * @return Collection<int, DealFinancial>
     */
    private function valuesFor(Collection $deals): Collection
    {
        return DealFinancial::query()->whereIn('deal_id', $deals->pluck('id')->all())->get()->keyBy('deal_id');
    }

    /**
     * @param  Collection<int, Client>  $clients
     * @return array<string, mixed>
     */
    private function formData(Deal $deal, Collection $clients, int $selectedClient): array
    {
        return [
            'deal' => $deal,
            'clients' => $clients,
            'selectedClient' => $selectedClient,
            'stages' => DealStage::query()->orderBy('position')->get(),
            'people' => $this->people(),
            'projects' => Project::query()->whereIn('client_id', $clients->pluck('id')->all())->orderBy('code')->get(['id', 'code', 'name', 'client_id']),
            'currencies' => self::CURRENCIES,
        ];
    }

    /** @return Collection<int, Client> Clients the viewer may add deals to. */
    private function clientsForNew(): Collection
    {
        return Client::query()->orderBy('name')->get()
            ->filter(fn (Client $c) => Gate::allows('create', [Deal::class, $c]))->values();
    }

    /** @return Collection<int, Person> Employees the viewer can see, as possible deal owners. */
    private function people(): Collection
    {
        return Person::query()->where('is_break_glass', false)->orderBy('full_name')->get()
            ->filter(fn (Person $p) => $p->isActive() && ! $p->isFreelancer())->values();
    }
}
