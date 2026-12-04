<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\Contact;
use App\Models\Person;
use Illuminate\Support\Facades\DB;

/**
 * Contacts follow their client: whoever can see the client can see its
 * contacts. Employees who can see the client may add and edit them;
 * freelancers only read. Removing a contact is for those who manage the client.
 */
class ContactPolicy
{
    public function viewAny(Person $viewer): bool
    {
        return true; // the list itself is filtered to what the viewer may see
    }

    public function view(Person $viewer, Contact $contact): bool
    {
        return ($client = self::client($contact->client_id)) !== null
            && (new ClientPolicy)->view($viewer, $client);
    }

    public function create(Person $viewer, Client $client): bool
    {
        return ! $viewer->isFreelancer() && (new ClientPolicy)->view($viewer, $client);
    }

    public function update(Person $viewer, Contact $contact): bool
    {
        return ! $viewer->isFreelancer() && $this->view($viewer, $contact);
    }

    public function delete(Person $viewer, Contact $contact): bool
    {
        return ($client = self::client($contact->client_id)) !== null
            && (new ClientPolicy)->update($viewer, $client);
    }

    /** Looked up directly so the rule doesn't depend on record filters. */
    public static function client(int $clientId): ?Client
    {
        $row = DB::table('clients')->where('id', $clientId)->first(['id', 'entity_id', 'owner_person_id']);

        return $row === null ? null : (new Client)->forceFill((array) $row);
    }
}
