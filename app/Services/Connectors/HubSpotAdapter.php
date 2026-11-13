<?php

namespace App\Services\Connectors;

use App\Models\Lead;
use App\Services\Crm\CrmPermanentException;
use App\Services\Crm\MapsCrmErrors;

/**
 * HubSpot, with the client's own private-app token. Finds the contact by email. A person who is already in HubSpot is NOT changed (their own data is not overwritten):
 * Routewise only adds a note to them. A new person is created with the standard fields only, so no custom property has to exist in the client's account.
 */
class HubSpotAdapter implements Adapter
{
    use MapsCrmErrors;

    private const BASE = 'https://api.hubapi.com';

    protected function vendor(): string
    {
        return 'HubSpot';
    }

    private function headers(array $secrets): array
    {
        $token = (string) ($secrets['token'] ?? '');
        if ($token === '') {
            throw new CrmPermanentException('No HubSpot token is saved.');
        }

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test(array $secrets): string
    {
        $this->call('GET', self::BASE.'/crm/v3/objects/contacts', 'connection test', ['headers' => $this->headers($secrets), 'query' => ['limit' => 1]]);

        return 'Connected to HubSpot. Contacts can be read.';
    }

    public function push(Lead $lead, array $secrets): string
    {
        if (blank($lead->email)) {
            throw new CrmPermanentException('This lead has no email address, which HubSpot needs to match a contact.');
        }
        $h = ['headers' => $this->headers($secrets)];
        $found = $this->call('POST', self::BASE.'/crm/v3/objects/contacts/search', 'contact search', $h + ['json' => [
            'filterGroups' => [['filters' => [['propertyName' => 'email', 'operator' => 'EQ', 'value' => $lead->email]]]], 'properties' => ['email'], 'limit' => 1,
        ]]);
        $id = $found->json('results.0.id');

        if (! $id) {
            $p = LeadPayload::for($lead);
            $props = array_filter(['email' => $p['email'], 'firstname' => $p['first_name'], 'lastname' => $p['last_name'], 'phone' => $p['phone'], 'company' => $p['company'], 'jobtitle' => $p['job_title']], fn ($v) => filled($v));
            $created = $this->call('POST', self::BASE.'/crm/v3/objects/contacts', 'contact', $h + ['json' => ['properties' => $props]]);
            $id = $created->json('id');
        }
        if (! $id) {
            throw new CrmPermanentException('HubSpot did not return a contact id.');
        }

        $body = nl2br(e(LeadPayload::note($lead)), false);
        $this->call('POST', self::BASE.'/crm/v3/objects/notes', 'note', $h + ['json' => [
            'properties' => ['hs_note_body' => $body, 'hs_timestamp' => (string) (now()->getTimestamp() * 1000)],
            'associations' => [['to' => ['id' => (string) $id], 'types' => [['associationCategory' => 'HUBSPOT_DEFINED', 'associationTypeId' => 202]]]],
        ]]);

        return (string) $id;
    }
}
