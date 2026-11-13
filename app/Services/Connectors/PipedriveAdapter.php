<?php

namespace App\Services\Connectors;

use App\Models\Lead;
use App\Services\Crm\CrmPermanentException;
use App\Services\Crm\MapsCrmErrors;

/**
 * Pipedrive, with the client's own API token. Finds the person by email (an existing person is reused and not changed), creates a Lead in the Leads Inbox for them
 * and adds a note with the enquiry. Deals are not created: the client decides in Pipedrive which leads become deals.
 */
class PipedriveAdapter implements Adapter
{
    use MapsCrmErrors;

    private const BASE = 'https://api.pipedrive.com/v1';

    protected function vendor(): string
    {
        return 'Pipedrive';
    }

    private function headers(array $secrets): array
    {
        $token = (string) ($secrets['token'] ?? '');
        if ($token === '') {
            throw new CrmPermanentException('No Pipedrive token is saved.');
        }

        return ['x-api-token' => $token];
    }

    public function test(array $secrets): string
    {
        $me = $this->call('GET', self::BASE.'/users/me', 'connection test', ['headers' => $this->headers($secrets)]);
        $name = $me->json('data.name');

        return 'Connected to Pipedrive'.(is_string($name) && $name !== '' ? ' as '.$name : '').'.';
    }

    public function push(Lead $lead, array $secrets): string
    {
        if (blank($lead->email)) {
            throw new CrmPermanentException('This lead has no email address, which Pipedrive needs to match a person.');
        }
        $h = ['headers' => $this->headers($secrets)];
        $found = $this->call('GET', self::BASE.'/persons/search', 'person search', $h + ['query' => ['term' => $lead->email, 'fields' => 'email', 'exact_match' => 'true', 'limit' => 1]]);
        $personId = $found->json('data.items.0.item.id');

        if (! $personId) {
            $p = LeadPayload::for($lead);
            $person = array_filter(['name' => $p['name'], 'email' => [['value' => $p['email'], 'primary' => true]], 'phone' => filled($p['phone']) ? [['value' => $p['phone'], 'primary' => true]] : null], fn ($v) => filled($v));
            $personId = $this->call('POST', self::BASE.'/persons', 'person', $h + ['json' => $person])->json('data.id');
        }
        if (! $personId) {
            throw new CrmPermanentException('Pipedrive did not return a person id.');
        }

        $title = mb_substr(($lead->company ?: $lead->fullName()).' - inbound enquiry', 0, 150);
        // A retry after a failed note must not create a second Lead for the same person: look for the one made before.
        $known = $this->call('GET', self::BASE.'/leads', 'lead search', $h + ['query' => ['person_id' => (int) $personId, 'limit' => 50]])->json('data');
        $leadId = null;
        foreach (is_array($known) && array_is_list($known) ? $known : [] as $row) {
            if (is_array($row) && ($row['title'] ?? null) === $title && empty($row['is_archived']) && ! empty($row['id'])) {
                $leadId = $row['id'];
                break;
            }
        }
        $leadId ??= $this->call('POST', self::BASE.'/leads', 'lead', $h + ['json' => ['title' => $title, 'person_id' => (int) $personId]])->json('data.id');
        if (! $leadId) {
            throw new CrmPermanentException('Pipedrive did not return a lead id.');
        }
        $this->call('POST', self::BASE.'/notes', 'note', $h + ['json' => ['content' => nl2br(e(LeadPayload::note($lead)), false), 'lead_id' => (string) $leadId]]);

        return (string) $leadId;
    }
}
