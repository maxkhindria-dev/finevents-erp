<?php

namespace App\Policies;

use App\Models\AccessReview;
use App\Models\Person;

/** The quarterly access review: run and signed off by a Super Admin or the Owner (CLAUDE.md §2). */
class AccessReviewPolicy
{
    public function viewAny(Person $viewer): bool
    {
        return $viewer->isLeadership() && ! $viewer->is_break_glass;
    }

    public function view(Person $viewer, AccessReview $review): bool
    {
        return $this->viewAny($viewer);
    }

    /** Signing off; the break-glass account is for emergencies, not for reviews. */
    public function create(Person $viewer): bool
    {
        return $this->viewAny($viewer);
    }

    public function update(Person $viewer, AccessReview $review): bool
    {
        return false; // a signed review is a record of what was checked; it never changes
    }

    public function delete(Person $viewer, AccessReview $review): bool
    {
        return false;
    }
}
