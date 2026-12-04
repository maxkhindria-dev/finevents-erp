<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\Deal;
use App\Models\Person;

/**
 * Deals follow their client, like contacts: visible to whoever can see the
 * client; employees may create and move them; freelancers only read.
 */
class DealPolicy
{
    public function viewAny(Person $viewer): bool
    {
        return true; // the list itself is filtered to what the viewer may see
    }

    public function view(Person $viewer, Deal $deal): bool
    {
        return ($client = ContactPolicy::client($deal->client_id)) !== null
            && (new ClientPolicy)->view($viewer, $client);
    }

    public function create(Person $viewer, Client $client): bool
    {
        return ! $viewer->isFreelancer() && (new ClientPolicy)->view($viewer, $client);
    }

    public function update(Person $viewer, Deal $deal): bool
    {
        return ! $viewer->isFreelancer() && $this->view($viewer, $deal);
    }

    public function delete(Person $viewer, Deal $deal): bool
    {
        return ($client = ContactPolicy::client($deal->client_id)) !== null
            && (new ClientPolicy)->update($viewer, $client);
    }
}
