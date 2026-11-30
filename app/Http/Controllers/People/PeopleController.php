<?php

namespace App\Http\Controllers\People;

use App\Access\AccessContext;
use App\Enums\PersonKind;
use App\Enums\PersonStatus;
use App\Enums\Role;
use App\Enums\SensitiveField;
use App\Http\Controllers\Controller;
use App\Models\Entity;
use App\Models\Person;
use App\Models\Team;
use App\People\PeopleAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PeopleController extends Controller
{
    public function __construct(private readonly PeopleAdmin $admin) {}

    /** Everyone the viewer may see (the record filter decides who that is). */
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'entity' => ['nullable', 'string', 'size:2'],
            'role' => ['nullable', Rule::enum(Role::class)],
            'status' => ['nullable', Rule::enum(PersonStatus::class)],
        ]);

        $people = Person::query()
            ->where('is_break_glass', false)
            ->with(['primaryEntity', 'team'])
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('full_name', 'like', '%'.$term.'%')->orWhere('email', 'like', '%'.$term.'%')))
            ->when($filters['entity'] ?? null, fn ($q, $code) => $q->whereHas('primaryEntity', fn ($e) => $e->where('code', $code)))
            ->when($filters['role'] ?? null, fn ($q, $role) => $q->where('role', $role))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->orderBy('full_name')
            ->paginate(50)
            ->withQueryString();

        return view('people.index', [
            'people' => $people,
            'filters' => $filters,
            'entities' => Entity::query()->orderBy('code')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $viewer = $this->viewer($request);
        $entities = Entity::query()->orderBy('code')->get()->filter(fn (Entity $e) => Gate::allows('create', [Person::class, $e]))->values();
        abort_if($entities->isEmpty(), 403);

        return view('people.invite', [
            'entities' => $entities,
            'teams' => Team::query()->whereIn('entity_id', $entities->pluck('id'))->orderBy('name')->get(),
            'defaultExpiry' => now()->addDays((int) config('finevents.freelancer_default_days'))->toDateString(),
            'domain' => (string) config('finevents.workspace_domain'),
            'viewer' => $viewer,
        ]);
    }

    public function store(Request $request, AccessContext $context): RedirectResponse
    {
        $domain = strtolower((string) config('finevents.workspace_domain'));

        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255', function ($attribute, $value, $fail) use ($domain, $context) {
                $email = strtolower((string) $value);
                if ($domain === '' || ! str_ends_with($email, '@'.$domain)) {
                    $fail("Use their FinEvents Google Workspace address (@{$domain}).");
                } elseif ($context->runAsSystem(fn () => Person::query()->where('email', $email)->exists())) {
                    $fail('Someone with this email address already has an account.');
                }
            }],
            'full_name' => ['required', 'string', 'max:120'],
            'entity_id' => ['required', 'integer'],
            'team_id' => ['nullable', 'integer'],
            'kind' => ['required', Rule::enum(PersonKind::class)],
            'access_expires_at' => ['nullable', 'required_if:kind,freelancer', 'date', 'after:today', 'before_or_equal:'.now()->addYear()->toDateString()],
        ], [
            'access_expires_at.required_if' => 'Freelancers need an end date for their access.',
            'access_expires_at.before_or_equal' => 'Freelancer access can be granted for up to one year at a time.',
        ]);

        $entity = Entity::query()->findOrFail((int) $data['entity_id']);
        Gate::authorize('create', [Person::class, $entity]);
        $teamId = $this->teamIdFor($data['team_id'] ?? null, $entity);

        $person = $this->admin->invite(
            $data['email'], $data['full_name'], $entity, $teamId, PersonKind::from($data['kind']),
            isset($data['access_expires_at']) ? Carbon::parse($data['access_expires_at'])->endOfDay() : null,
        );

        return redirect()->route('people.show', $person)
            ->with('status', "{$person->full_name} can now sign in with their FinEvents Google account. They start as a User with no project access.");
    }

    public function show(Request $request, Person $person): View
    {
        $person->load(['primaryEntity', 'team', 'extraEntities', 'sensitiveGrants']);

        return view('people.show', [
            'person' => $person,
            'entities' => Entity::query()->orderBy('code')->get(),
            'teams' => Team::query()->where('entity_id', $person->primary_entity_id)->orderBy('name')->get(),
            'roles' => collect(Role::cases())->filter(fn (Role $role) => $role === $person->role || Gate::allows('changeRole', [$person, $role]))->values(),
            'fields' => SensitiveField::cases(),
            'hasSecondFactor' => DB::table('mfa_credentials')->where('person_id', $person->id)->exists()
                || DB::table('passkeys')->where('person_id', $person->id)->exists(),
        ]);
    }

    public function update(Request $request, Person $person): RedirectResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:120'],
            'team_id' => ['nullable', 'integer'],
            'kind' => ['required', Rule::enum(PersonKind::class)],
            'access_expires_at' => ['nullable', 'required_if:kind,freelancer', 'date', 'after:today', 'before_or_equal:'.now()->addYear()->toDateString()],
        ], ['access_expires_at.required_if' => 'Freelancers need an end date for their access.']);

        $entity = Entity::query()->findOrFail($person->primary_entity_id);

        $this->admin->updateDetails(
            $person, $data['full_name'], $this->teamIdFor($data['team_id'] ?? null, $entity), PersonKind::from($data['kind']),
            isset($data['access_expires_at']) ? Carbon::parse($data['access_expires_at'])->endOfDay() : null,
        );

        return back()->with('status', 'Details saved.');
    }

    /** A team must belong to the person's entity, and be visible to the viewer. */
    private function teamIdFor(mixed $teamId, Entity $entity): ?int
    {
        if ($teamId === null || $teamId === '') {
            return null;
        }

        $team = Team::query()->where('entity_id', $entity->id)->find((int) $teamId);
        abort_if($team === null, 422, 'That team is not in this entity.');

        return $team->id;
    }

    private function viewer(Request $request): Person
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof Person, 403);

        return $viewer;
    }
}
