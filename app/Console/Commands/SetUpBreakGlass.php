<?php

namespace App\Console\Commands;

use App\Access\AccessContext;
use App\Auth\BreakGlass;
use App\Models\Entity;
use Illuminate\Console\Command;

/**
 * Issues the sealed break-glass credentials. Run by the Owner only, from the
 * hosting console. The credentials are printed once: print them, seal them in
 * an envelope, store it somewhere safe and offline. Running it again replaces
 * the credentials, so any old envelope stops working.
 */
class SetUpBreakGlass extends Command
{
    protected $signature = 'finevents:break-glass:setup {--entity=FR : Entity the account belongs to}';

    protected $description = 'Create or replace the sealed break-glass credentials (shown once)';

    public function handle(BreakGlass $breakGlass, AccessContext $context): int
    {
        $entity = $context->runAsSystem(fn () => Entity::query()->where('code', (string) $this->option('entity'))->first());

        if ($entity === null) {
            $this->error('Unknown entity. Run the entity seeder first.');

            return self::FAILURE;
        }

        $replacing = $breakGlass->account() !== null;

        if (! $this->confirm($replacing
            ? 'This REPLACES the break-glass credentials. The current sealed envelope will stop working. Continue?'
            : 'Create the break-glass account and print its credentials now?')) {
            return self::FAILURE;
        }

        $issued = $breakGlass->issueCredentials($entity);

        $this->newLine();
        $this->warn('Shown once. Print this, seal it in an envelope, and store it offline (e.g. a safe). Do not save it on a computer.');
        $this->newLine();
        $this->line('  Sign-in page:     '.url('/break-glass'));
        $this->line('  Passphrase:       '.$issued['passphrase']);
        $this->line('  Authenticator key: '.trim(chunk_split($issued['secret'], 4, ' ')));
        $this->line('  (or add this to an authenticator app: '.$issued['otpauth'].')');
        $this->newLine();
        $this->line('Every use, or attempted use, is emailed to the Owner and recorded in the audit log.');

        return self::SUCCESS;
    }
}
