<?php

namespace App\Policies;

use App\Models\DealStage;
use App\Models\Person;

/** Stage names are readable by everyone signed in; only leadership may change the pipeline. */
class DealStagePolicy
{
    public function viewAny(Person $viewer): bool
    {
        return true;
    }

    public function view(Person $viewer, DealStage $stage): bool
    {
        return true;
    }

    public function create(Person $viewer): bool
    {
        return $viewer->isLeadership();
    }

    public function update(Person $viewer, DealStage $stage): bool
    {
        return $viewer->isLeadership();
    }

    public function delete(Person $viewer, DealStage $stage): bool
    {
        return $viewer->isLeadership();
    }
}
