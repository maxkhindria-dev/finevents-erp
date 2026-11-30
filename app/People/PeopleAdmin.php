<?php

namespace App\People;

use App\Access\AccessContext;
use App\Audit\AuditLogger;
use App\Enums\PersonKind;
use App\Enums\PersonStatus;
use App\Enums\Role;
use App\Enums\SensitiveField;
use App\Models\Entity;
use App\Models\MfaCredential;
use App\Models\Passkey;
use App\Models\Person;
use App\Models\SensitiveGrant;
use App\Security\SecurityAlerts;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Everything an admin can do to a person's account. Permission checks happen
 * in the controllers (policies) before any of this runs; this class makes each
 * change, records it in the audit log and, where the brief asks for it
 * (role changes, permission grants, offboarding), emails the Owner.
 */
class PeopleAdmin
{
    public function __construct(
        private readonly AccessContext $context,
        private readonly AuditLogger $audit,
        private readonly SecurityAlerts $alerts,
    ) {}

    /** New people always start as a User with no project access (least privilege). */
    public function invite(string $email, string $fullName, Entity $entity, ?int $teamId, PersonKind $kind, ?Carbon $expiresAt): Person
    {
        $person = new Person;
        $person->forceFill([
            'email' => strtolower(trim($email)),
            'full_name' => trim($fullName),
            'primary_entity_id' => $entity->id,
            'team_id' => $teamId,
            'kind' => $kind,
            'access_expires_at' => $kind === PersonKind::Freelancer ? $expiresAt : null,
            'role' => Role::User,
            'status' => PersonStatus::Active,
        ])->save();

        return $person;
    }

    public function updateDetails(Person $person, string $fullName, ?int $teamId, PersonKind $kind, ?Carbon $expiresAt): void
    {
        $person->forceFill([
            'full_name' => trim($fullName),
            'team_id' => $teamId,
            'kind' => $kind,
            'access_expires_at' => $kind === PersonKind::Freelancer ? $expiresAt : null,
        ])->save();
    }

    public function changeRole(Person $person, Role $newRole): void
    {
        $old = $person->role;

        if ($old === $newRole) {
            return;
        }

        $person->forceFill(['role' => $newRole])->save(); // the before/after is audited automatically

        $this->alertOwner('Role changed', "{$person->full_name} was changed from {$old->label()} to {$newRole->label()}.", $person);
    }

    /** @param list<int> $entityIds extra entities, beyond the person's primary one */
    public function setExtraEntities(Person $person, array $entityIds): void
    {
        $entityIds = array_values(array_diff(array_unique($entityIds), [$person->primary_entity_id]));
        $before = $this->extraEntityCodes($person);

        DB::transaction(function () use ($person, $entityIds): void {
            DB::table('person_entity_access')->where('person_id', $person->id)->whereNotIn('entity_id', $entityIds)->delete();

            foreach ($entityIds as $entityId) {
                DB::table('person_entity_access')->insertOrIgnore([
                    'person_id' => $person->id,
                    'entity_id' => $entityId,
                    'granted_by' => $this->context->viewer()?->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        $after = $this->extraEntityCodes($person);

        if ($before === $after) {
            return;
        }

        $this->audit->record('person.entity_access_changed', 'person', $person->id, $person->primary_entity_id,
            before: ['extra_entities' => $before], after: ['extra_entities' => $after]);
        $this->alertOwner('Entity access changed', "{$person->full_name} can now also see: ".($after === [] ? 'no other entities' : implode(', ', $after)).'.', $person);
    }

    public function grantSensitive(Person $person, SensitiveField $field, Entity $entity, ?Carbon $expiresAt): SensitiveGrant
    {
        $grant = SensitiveGrant::query()->where('person_id', $person->id)->where('field', $field->value)->where('entity_id', $entity->id)->first()
            ?? new SensitiveGrant;

        $grant->forceFill([
            'person_id' => $person->id,
            'field' => $field,
            'entity_id' => $entity->id,
            'granted_by' => $this->context->viewer()?->id,
            'expires_at' => $expiresAt,
        ])->save();

        $this->alertOwner('Sensitive permission granted',
            "{$person->full_name} can now see ".self::fieldLabel($field)." for {$entity->name}".($expiresAt ? ' until '.$expiresAt->toDateString() : '').'.', $person);

        return $grant;
    }

    public function revokeSensitive(Person $person, SensitiveGrant $grant): void
    {
        $label = self::fieldLabel($grant->field);
        $grant->delete();

        $this->alertOwner('Sensitive permission removed', "{$person->full_name} can no longer see {$label}.", $person);
    }

    /**
     * One-click offboarding (CLAUDE.md §2): the account is blocked, every open
     * session ends at once, and their keys, second-factor setup and special
     * permissions are removed. History (audit, past work) is kept.
     */
    public function offboard(Person $person): void
    {
        $removed = DB::transaction(function () use ($person): array {
            $person->forceFill(['status' => PersonStatus::Offboarded])->save();

            $sessions = DB::table('sessions')->where('user_id', $person->id)->delete();

            $this->context->runAsSystem(function () use ($person): void {
                Passkey::query()->where('person_id', $person->id)->get()->each(fn (Passkey $k) => $k->delete());
                MfaCredential::query()->where('person_id', $person->id)->get()->each(fn (MfaCredential $c) => $c->delete());
                SensitiveGrant::query()->where('person_id', $person->id)->get()->each(fn (SensitiveGrant $g) => $g->delete());
            });

            DB::table('person_entity_access')->where('person_id', $person->id)->delete();

            return ['sessions_ended' => $sessions];
        });

        $this->audit->record('person.offboarded', 'person', $person->id, $person->primary_entity_id, after: $removed);
        $this->alertOwner('Person offboarded',
            "{$person->full_name} was offboarded. Remember to suspend their Google Workspace account too.", $person);
    }

    /** For a lost phone or key: they set up a new second factor at their next sign-in. */
    public function resetSecondFactor(Person $person): void
    {
        DB::table('sessions')->where('user_id', $person->id)->delete();

        $this->context->runAsSystem(function () use ($person): void {
            Passkey::query()->where('person_id', $person->id)->get()->each(fn (Passkey $k) => $k->delete());
            MfaCredential::query()->where('person_id', $person->id)->get()->each(fn (MfaCredential $c) => $c->delete());
        });

        $this->audit->record('person.second_factor_reset', 'person', $person->id, $person->primary_entity_id);
        $this->alertOwner('Two-step verification reset',
            "{$person->full_name}'s two-step verification was reset. They will set it up again at their next sign-in.", $person);
    }

    public static function fieldLabel(SensitiveField $field): string
    {
        return match ($field) {
            SensitiveField::BankDetails => 'bank details',
            SensitiveField::DayRates => 'day rates',
            SensitiveField::Salaries => 'salaries',
            SensitiveField::DealValues => 'deal values and budgets',
        };
    }

    /** @return list<string> */
    private function extraEntityCodes(Person $person): array
    {
        $codes = DB::table('person_entity_access')
            ->join('entities', 'entities.id', '=', 'person_entity_access.entity_id')
            ->where('person_entity_access.person_id', $person->id)
            ->orderBy('entities.code')->pluck('entities.code')
            ->map(fn ($code) => (string) $code)->all();

        return array_values($codes);
    }

    private function alertOwner(string $subject, string $summary, Person $person): void
    {
        $actor = $this->context->viewer();

        $this->alerts->send($subject, $summary, [
            'Changed by' => $actor === null ? 'system' : "{$actor->full_name} ({$actor->email})",
            'Person' => "{$person->full_name} ({$person->email})",
            'Time (UTC)' => now('UTC')->format('Y-m-d H:i:s'),
        ]);
    }
}
