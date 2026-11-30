<?php

namespace App\Console\Commands;

use App\Access\AccessContext;
use App\Enums\PersonStatus;
use App\Enums\Role;
use App\Mail\SecurityAlert;
use App\Models\AccessReview;
use App\Models\Person;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/** Weekly: if this quarter's access review isn't signed off two weeks in, remind leadership. */
class RemindAccessReview extends Command
{
    protected $signature = 'finevents:access-review:remind';

    protected $description = 'Remind the Owner and Super Admins if this quarter\'s access review is overdue';

    public function handle(AccessContext $context): int
    {
        $period = AccessReview::periodFor(now());
        $quarterStart = now()->firstOfQuarter();

        if (now()->lt($quarterStart->copy()->addDays(14))) {
            $this->info("{$period}: not due yet.");

            return self::SUCCESS;
        }

        $done = $context->runAsSystem(fn () => AccessReview::query()->where('period', $period)->exists());

        if ($done) {
            $this->info("{$period}: already signed off.");

            return self::SUCCESS;
        }

        $leaders = $context->runAsSystem(fn () => Person::query()
            ->whereIn('role', [Role::Owner->value, Role::SuperAdmin->value])
            ->where('is_break_glass', false)->where('status', PersonStatus::Active->value)
            ->pluck('email')->all());

        if ($leaders !== []) {
            Mail::to($leaders)->send(new SecurityAlert(
                "Access review {$period} is due",
                "This quarter's access review hasn't been signed off yet. Open FinEvents ERP → Access review, check every account, and sign it off.",
            ));
        }

        $this->info("{$period}: reminder sent to ".count($leaders).' people.');

        return self::SUCCESS;
    }
}
