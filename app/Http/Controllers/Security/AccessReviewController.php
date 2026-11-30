<?php

namespace App\Http\Controllers\Security;

use App\Access\AccessContext;
use App\Enums\PersonKind;
use App\Enums\PersonStatus;
use App\Http\Controllers\Controller;
use App\Models\AccessReview;
use App\Models\Person;
use App\People\PeopleAdmin;
use App\Security\SecurityAlerts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * The quarterly access review (CLAUDE.md §2): every account, role, access and
 * last sign-in on one screen, with risks flagged, signed off once per quarter
 * by a Super Admin or the Owner. The sign-off freezes a snapshot as evidence.
 */
class AccessReviewController extends Controller
{
    public function index(AccessContext $context): View
    {
        $period = AccessReview::periodFor(now());

        return view('security.access-review', [
            'period' => $period,
            'rows' => $this->rows($context),
            'signedOff' => AccessReview::query()->where('period', $period)->with('reviewer')->first(),
            'history' => AccessReview::query()->with('reviewer')->orderByDesc('period')->limit(12)->get(),
        ]);
    }

    public function show(AccessReview $review): View
    {
        return view('security.access-review-snapshot', ['review' => $review->load('reviewer')]);
    }

    public function store(Request $request, AccessContext $context, SecurityAlerts $alerts): RedirectResponse
    {
        $data = $request->validate([
            'confirm' => ['accepted'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['confirm.accepted' => 'Tick the box to confirm you have reviewed every account.']);

        $period = AccessReview::periodFor(now());

        if (AccessReview::query()->where('period', $period)->exists()) {
            return back()->withErrors(['confirm' => "The {$period} review is already signed off."]);
        }

        $reviewer = $request->user();
        abort_unless($reviewer instanceof Person, 403);

        $review = new AccessReview;
        $review->forceFill([
            'period' => $period,
            'reviewed_by' => $reviewer->id,
            'signed_at' => now(),
            'notes' => $data['notes'] ?? null,
            'snapshot' => $this->rows($context),
        ])->save();

        $alerts->send("Access review {$period} signed off", "{$reviewer->full_name} signed off the {$period} access review.", [
            'Accounts reviewed' => (string) count($review->snapshot),
            'Flagged' => (string) collect($review->snapshot)->filter(fn ($r) => $r['flags'] !== [])->count(),
        ]);

        return redirect()->route('access-review.index')->with('status', "The {$period} access review is signed off. A frozen copy has been saved as evidence.");
    }

    /**
     * Everyone who isn't offboarded, with the risks a reviewer should look at.
     *
     * @return list<array<string, mixed>>
     */
    private function rows(AccessContext $context): array
    {
        $people = $context->runAsSystem(fn () => Person::query()
            ->where('status', '!=', PersonStatus::Offboarded->value)
            ->with(['primaryEntity', 'team', 'extraEntities', 'sensitiveGrants'])
            ->orderBy('role')->orderBy('full_name')->get());

        $entityNames = DB::table('entities')->pluck('code', 'id');

        return array_values($people->map(function (Person $p) use ($entityNames) {
            $flags = [];
            if ($p->is_break_glass) {
                $flags[] = 'Break-glass account: check the envelope is still sealed';
            } elseif ($p->last_login_at === null && $p->created_at?->lt(now()->subDays(30))) {
                $flags[] = 'Never signed in (invited over 30 days ago)';
            } elseif ($p->last_login_at?->lt(now()->subDays(90))) {
                $flags[] = 'No sign-in for over 90 days';
            }
            if ($p->kind === PersonKind::Freelancer && $p->access_expires_at?->isFuture() && $p->access_expires_at->lt(now()->addDays(14))) {
                $flags[] = 'Freelancer access ends within 14 days';
            }
            if ($p->status === PersonStatus::Suspended) {
                $flags[] = 'Suspended: offboard if they have left';
            }
            if ($p->kind === PersonKind::Freelancer && $p->access_expires_at?->isPast()) {
                $flags[] = 'Freelancer access has ended: offboard if finished';
            }

            return [
                'id' => $p->id,
                'name' => $p->full_name,
                'email' => $p->email,
                'role' => $p->role->label(),
                'entity' => (string) ($entityNames[$p->primary_entity_id] ?? ''),
                'extra_entities' => $p->extraEntities->pluck('code')->sort()->values()->all(),
                'team' => $p->team?->name,
                'type' => $p->kind === PersonKind::Freelancer ? 'Freelancer until '.$p->access_expires_at?->toDateString() : 'Employee',
                'status' => ucfirst($p->status->value),
                'last_sign_in' => $p->last_login_at?->toDateString(),
                'sensitive' => $p->sensitiveGrants->map(fn ($g) => ucfirst(PeopleAdmin::fieldLabel($g->field)).' ('.($entityNames[$g->entity_id] ?? '?').')')->values()->all(),
                'flags' => $flags,
            ];
        })->all());
    }
}
