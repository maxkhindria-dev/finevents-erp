<?php

namespace App\Policies;

use App\Models\Deal;
use App\Models\DealFinancial;
use App\Models\Person;
use Illuminate\Support\Facades\DB;

/** Deal value and margin: employees who can see the deal (decided 4 Dec 2026); never freelancers. */
class DealFinancialPolicy
{
    public function view(Person $viewer, DealFinancial $financial): bool
    {
        return ! $viewer->isFreelancer()
            && ($deal = $this->deal($financial)) !== null
            && (new DealPolicy)->view($viewer, $deal);
    }

    public function update(Person $viewer, DealFinancial $financial): bool
    {
        return ! $viewer->isFreelancer()
            && ($deal = $this->deal($financial)) !== null
            && (new DealPolicy)->update($viewer, $deal);
    }

    /** Looked up directly so the rule doesn't depend on record filters. */
    private function deal(DealFinancial $financial): ?Deal
    {
        $row = DB::table('deals')->where('id', $financial->deal_id)->first(['id', 'client_id']);

        return $row === null ? null : (new Deal)->forceFill(['id' => $row->id, 'client_id' => $row->client_id]);
    }
}
