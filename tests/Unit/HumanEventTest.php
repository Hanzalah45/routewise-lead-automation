<?php

namespace Tests\Unit;

use App\Support\HumanEvent;
use PHPUnit\Framework\TestCase;

class HumanEventTest extends TestCase
{
    public function test_system_sentences_become_plain_ones(): void
    {
        $this->assertSame('Moved from Emma Anderson to Maya Brooks.', HumanEvent::text('Reassigned from Emma Anderson to Maya Brooks (Maya Brooks: covers US, handles enterprise, no leads yet today.) with 15 minutes to respond.'));
        $this->assertSame('Saved to your CRM.', HumanEvent::text('Saved to the CRM (contact ct_dlzy9b6cgg, deal dl_xntri2lda2) on attempt 1.'));
        $this->assertSame('The owner was updated in your CRM.', HumanEvent::text('CRM contact owner updated after the escalation.'));
        $this->assertSame('Rated high priority.', HumanEvent::text('Scored 80 (hot).'));
        $this->assertSame('They wrote again.', HumanEvent::text('Another submission arrived from the same person (lead #30).'));
        $this->assertSame('Routed to Emma Anderson, who covers this region and customer type.', HumanEvent::text('Emma Anderson: covers DE, handles enterprise, no leads yet today.'));
    }

    public function test_a_sentence_that_is_already_plain_is_left_alone(): void
    {
        $this->assertSame('Received from Website contact form.', HumanEvent::text('Received from Website contact form.'));
    }

    public function test_internal_ids_in_brackets_are_removed(): void
    {
        $this->assertSame('Linked to the deal.', HumanEvent::text('Linked to the deal (dl_abc123).'));
    }
}
