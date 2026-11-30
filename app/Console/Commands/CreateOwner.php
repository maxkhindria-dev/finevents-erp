<?php

namespace App\Console\Commands;

use App\Access\AccessContext;
use App\Enums\Role;
use App\Models\Entity;
use App\Models\Person;
use Illuminate\Console\Command;

/**
 * Creates the Owner's account, once. Nobody can sign in until this exists,
 * and the admin screens deliberately can't create an Owner.
 */
class CreateOwner extends Command
{
    protected $signature = 'finevents:owner:create {email} {name} {--entity=FR}';

    protected $description = 'Create the single Owner account (once)';

    public function handle(AccessContext $context): int
    {
        return $context->runAsSystem(function (): int {
            if (Person::query()->where('role', Role::Owner->value)->where('is_break_glass', false)->exists()) {
                $this->error('An Owner already exists. There can only be one.');

                return self::FAILURE;
            }

            $domain = (string) config('finevents.workspace_domain');
            $email = strtolower((string) $this->argument('email'));

            if ($domain === '' || ! str_ends_with($email, '@'.$domain)) {
                $this->error("The Owner must use a FinEvents Google Workspace address (@{$domain}).");

                return self::FAILURE;
            }

            $entity = Entity::query()->where('code', (string) $this->option('entity'))->first();

            if ($entity === null) {
                $this->error('Unknown entity. Run the entity seeder first.');

                return self::FAILURE;
            }

            $owner = new Person;
            $owner->forceFill([
                'email' => $email,
                'full_name' => (string) $this->argument('name'),
                'primary_entity_id' => $entity->id,
                'role' => Role::Owner,
            ])->save();

            $this->info("Owner account created for {$email}. Sign in with Google, then register two security keys.");

            return self::SUCCESS;
        });
    }
}
