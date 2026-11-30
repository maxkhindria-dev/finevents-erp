<?php

namespace App\Http\Controllers\Security;

use App\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\Person;
use App\Security\SecurityAlerts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The audit log viewer (Owner and Super Admins). Read-only: nobody can change
 * the log from here or anywhere else.
 */
class AuditLogController extends Controller
{
    /** Groups of actions offered in the filter. */
    public const CATEGORIES = [
        'auth.' => 'Sign-ins and two-step checks',
        'person.' => 'People and access changes',
        'access.' => 'Refused access',
        'security.' => 'Security warnings',
        'break_glass.' => 'Break-glass account',
        'project' => 'Projects and budgets',
        'client.' => 'Clients',
        'document.' => 'Documents',
        'sensitive_grant.' => 'Sensitive permissions',
        'audit.' => 'Audit log exports',
    ];

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        $events = $this->query($filters)->orderByDesc('seq')->paginate(50)->withQueryString();
        $names = DB::table('people')->whereIn('id', $events->pluck('actor_person_id')->merge($events->pluck('target_id'))->filter()->unique())
            ->pluck('full_name', 'id');

        return view('security.audit-log', [
            'events' => $events,
            'names' => $names,
            'filters' => $filters,
            'categories' => self::CATEGORIES,
            'lastCheck' => DB::table('audit_checks')->orderByDesc('id')->first(),
        ]);
    }

    /** CSV of the filtered log. A mass export: Owner only, fresh check, audited and alerted. */
    public function export(Request $request, AuditLogger $audit, SecurityAlerts $alerts): StreamedResponse
    {
        $filters = $this->filters($request);
        $count = $this->query($filters)->count();
        $viewer = $request->user();

        $audit->record('audit.exported', after: ['filters' => array_filter($filters), 'entries' => $count]);
        $alerts->send('Audit log exported', 'The audit log was exported as a file.', [
            'Exported by' => $viewer instanceof Person ? "{$viewer->full_name} ({$viewer->email})" : 'unknown',
            'Entries' => (string) $count,
            'Time (UTC)' => now('UTC')->format('Y-m-d H:i:s'),
        ]);

        $query = $this->query($filters)->orderBy('seq');

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, ['seq', 'occurred_at_utc', 'actor_type', 'actor_person_id', 'action', 'target_type', 'target_id', 'entity_id', 'before', 'after', 'ip', 'country', 'hash'], escape: '');
            foreach ($query->lazyById(500, 'seq') as $event) {
                /** @var AuditEvent $event */
                fputcsv($out, array_map(fn ($v) => self::safeCell($v), [
                    $event->seq, $event->occurred_at, $event->actor_type, $event->actor_person_id, $event->action,
                    $event->target_type, $event->target_id, $event->entity_id, $event->before, $event->after,
                    $event->ip, $event->country, $event->hash,
                ]), escape: '');
            }
            fclose($out);
        }, 'finevents-audit-log-'.now('UTC')->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Stops spreadsheet programs from treating a cell as a formula
     * (CSV injection): text starting with = + - @ gets a leading apostrophe.
     */
    public static function safeCell(mixed $value): string
    {
        $text = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'".$text : $text;
    }

    /** @return array{category: ?string, person: ?int, from: ?string, to: ?string} */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'category' => ['nullable', 'string', 'in:'.implode(',', array_keys(self::CATEGORIES))],
            'person' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return [
            'category' => $data['category'] ?? null,
            'person' => isset($data['person']) ? (int) $data['person'] : null,
            'from' => $data['from'] ?? null,
            'to' => $data['to'] ?? null,
        ];
    }

    /**
     * @param  array{category: ?string, person: ?int, from: ?string, to: ?string}  $filters
     * @return Builder<AuditEvent>
     */
    private function query(array $filters): Builder
    {
        return AuditEvent::query()
            ->when($filters['category'], fn (Builder $q, string $prefix) => $q->where('action', 'like', $prefix.'%'))
            ->when($filters['person'], fn (Builder $q, int $id) => $q->where(fn (Builder $w) => $w
                ->where('actor_person_id', $id)->orWhere(fn (Builder $t) => $t->where('target_type', 'person')->where('target_id', $id))))
            ->when($filters['from'], fn (Builder $q, string $from) => $q->where('occurred_at', '>=', $from.' 00:00:00'))
            ->when($filters['to'], fn (Builder $q, string $to) => $q->where('occurred_at', '<=', $to.' 23:59:59.999999'));
    }
}
