<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Message;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/**
 * Every inbound channel answers "same event twice" by checking first, but two deliveries can both pass the check at the same moment. The
 * database is the last line: these unique rules must exist, so a later migration cannot quietly drop one.
 */
class IdempotencyGuardTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    /** @return array<string,array{0:string,1:list<string>}> */
    public static function rules(): array
    {
        return [
            'a lead from a source, by its external id' => ['leads', ['lead_source_id', 'external_id']],
            'a payment event, by the provider event id' => ['billing_events', ['provider_event_id']],
            'a call, by its provider call id' => ['call_records', ['workspace_id', 'provider', 'provider_call_id']],
            'a processed provider event' => ['provider_events', ['workspace_id', 'provider', 'event_key']],
            'an unmatched message, by its provider id' => ['unmatched_messages', ['workspace_id', 'channel', 'external_id']],
            'a WhatsApp message, by its provider id' => ['messages', ['workspace_id', 'channel', 'external_id']],
        ];
    }

    /** @dataProvider rules */
    #[\PHPUnit\Framework\Attributes\DataProvider('rules')]
    public function test_the_unique_rule_exists(string $table, array $columns): void
    {
        $found = collect(Schema::getIndexes($table))->contains(fn ($i) => $i['unique'] && $i['columns'] === $columns);

        $this->assertTrue($found, "{$table} must have a unique index on (".implode(', ', $columns).')');
    }

    public function test_two_messages_with_the_same_provider_id_cannot_both_be_stored(): void
    {
        $this->seedScoring();
        $this->owner('Sam Ortega');
        $this->webhook($this->source(), $this->goodLead())->assertCreated();
        $lead = Lead::firstOrFail();
        $row = ['lead_id' => $lead->id, 'direction' => 'in', 'channel' => 'whatsapp', 'kind' => 'inbound', 'body' => 'hi', 'status' => 'received', 'external_id' => 'wamid.SAME'];

        Message::create($row);

        $this->expectException(UniqueConstraintViolationException::class);
        Message::create($row);
    }

    public function test_messages_without_a_provider_id_are_not_affected(): void
    {
        $this->seedScoring();
        $this->owner('Sam Ortega');
        $this->webhook($this->source(), $this->goodLead())->assertCreated();
        $lead = Lead::firstOrFail();
        $row = ['lead_id' => $lead->id, 'direction' => 'out', 'channel' => 'whatsapp', 'kind' => 'manual', 'body' => 'a', 'status' => 'recorded', 'external_id' => null];

        Message::create($row);
        Message::create($row);

        $this->assertSame(2, Message::whereNull('external_id')->where('kind', 'manual')->count());
    }
}
