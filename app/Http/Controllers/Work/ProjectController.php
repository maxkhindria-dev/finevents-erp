<?php

namespace App\Http\Controllers\Work;

use App\Enums\ProjectStatus;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Entity;
use App\Models\Person;
use App\Models\Project;
use App\Models\ProjectFinancial;
use App\Work\Memberships;
use App\Work\ProjectCodes;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProjectController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(ProjectStatus::class)],
        ]);

        return view('work.projects.index', [
            'projects' => Project::query()->with(['client', 'entity'])
                ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$term.'%')->orWhere('code', 'like', '%'.$term.'%')))
                ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
                ->orderByDesc('starts_on')->orderByDesc('id')->paginate(50)->withQueryString(),
            'filters' => $filters,
            'canCreate' => Client::query()->get()->contains(fn (Client $c) => Gate::allows('create', [Project::class, $this->entityOf($c)])),
        ]);
    }

    public function create(Request $request): View
    {
        $clients = Client::query()->with('entity')->orderBy('name')->get()
            ->filter(fn (Client $c) => Gate::allows('create', [Project::class, $this->entityOf($c)]))->values();
        abort_if($clients->isEmpty(), 403);

        return view('work.projects.form', [
            'project' => new Project(['client_id' => $request->integer('client') ?: null]),
            'clients' => $clients,
        ]);
    }

    public function store(Request $request, ProjectCodes $codes): RedirectResponse
    {
        $data = $this->validated($request, withClient: true);
        $client = Client::query()->findOrFail((int) $data['client_id']);   // must be a client the viewer can see
        $entity = $this->entityOf($client);
        Gate::authorize('create', [Project::class, $entity]);

        // Two people creating a project at the same moment: the second takes the next number.
        for ($attempt = 1; ; $attempt++) {
            try {
                $project = new Project;
                $project->forceFill([
                    'code' => $codes->next($entity),
                    'client_id' => $client->id,
                    'entity_id' => $entity->id,
                    'name' => $data['name'],
                    'venue' => $data['venue'] ?? null,
                    'starts_on' => $data['starts_on'] ?? null,
                    'ends_on' => $data['ends_on'] ?? null,
                    'status' => ProjectStatus::Planned,
                    'drive_folder_id' => $data['drive_folder_id'] ?? null,
                ])->save();
                break;
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 3) {
                    throw $e;
                }
            }
        }

        return redirect()->route('projects.show', $project)->with('status', "Project {$project->code} created.");
    }

    public function show(Project $project): View
    {
        $financial = ProjectFinancial::query()->where('project_id', $project->id)->first();   // only if allowed to see budgets
        $canEditBudget = Gate::allows('update', $project) && Gate::allows('update', $financial ?? $this->newFinancial($project));

        return view('work.projects.show', [
            'project' => $project->load(['client', 'entity']),
            'members' => DB::table('project_members')->join('people', 'people.id', '=', 'project_members.person_id')
                ->where('project_id', $project->id)->orderBy('full_name')->get(['people.id', 'full_name', 'people.kind']),
            'financial' => $financial,
            'canSeeBudget' => $financial !== null || $canEditBudget,
            'canEditBudget' => $canEditBudget,
            'candidates' => Gate::allows('manageMembers', $project) ? $this->candidates() : collect(),
        ]);
    }

    public function edit(Project $project): View
    {
        return view('work.projects.form', ['project' => $project, 'clients' => collect([$project->client])]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $data = $this->validated($request, withClient: false);
        $project->forceFill([
            'name' => $data['name'],
            'venue' => $data['venue'] ?? null,
            'starts_on' => $data['starts_on'] ?? null,
            'ends_on' => $data['ends_on'] ?? null,
            'status' => $data['status'] ?? $project->status,
            'drive_folder_id' => $data['drive_folder_id'] ?? null,
        ])->save();

        return redirect()->route('projects.show', $project)->with('status', 'Project saved.');
    }

    public function setMembers(Request $request, Project $project, Memberships $memberships): RedirectResponse
    {
        $ids = $request->validate(['members' => ['array'], 'members.*' => ['integer']])['members'] ?? [];
        $allowed = $this->candidates()->pluck('id')->all();   // only people the viewer can see

        $memberships->setProjectMembers($project, array_values(array_intersect(array_map('intval', $ids), $allowed)));

        return back()->with('status', 'Project team saved.');
    }

    /** The budget: needs the deal-values permission for this entity (or leadership). */
    public function setBudget(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate(['budget' => ['required', 'numeric', 'min:0', 'max:100000000', 'decimal:0,2']]);

        $financial = ProjectFinancial::query()->where('project_id', $project->id)->first() ?? $this->newFinancial($project);
        Gate::authorize('update', $financial);

        $financial->forceFill(['project_id' => $project->id, 'budget' => number_format((float) $data['budget'], 2, '.', '')])->save();

        return back()->with('status', 'Budget saved.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $withClient): array
    {
        return $request->validate(array_filter([
            'client_id' => $withClient ? ['required', 'integer'] : null,
            'name' => ['required', 'string', 'max:160'],
            'venue' => ['nullable', 'string', 'max:160'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'status' => $withClient ? null : ['required', Rule::enum(ProjectStatus::class)],
            'drive_folder_id' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_-]+$/'],
        ]), ['drive_folder_id.regex' => 'Paste only the folder ID: the letters and numbers after /folders/ in the Drive link.']);
    }

    private function entityOf(Client $client): Entity
    {
        return Entity::query()->findOrFail($client->entity_id);
    }

    private function newFinancial(Project $project): ProjectFinancial
    {
        return (new ProjectFinancial)->forceFill(['project_id' => $project->id]);
    }

    /** @return Collection<int, Person> */
    private function candidates()
    {
        return Person::query()->where('is_break_glass', false)->orderBy('full_name')->get()
            ->filter(fn (Person $p) => $p->isActive())->values();
    }
}
