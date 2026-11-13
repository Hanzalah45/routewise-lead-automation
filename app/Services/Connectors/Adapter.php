<?php

namespace App\Services\Connectors;

use App\Models\Lead;
use App\Services\Crm\CrmPermanentException;
use App\Services\Crm\CrmTransientException;

/** One outside tool. Both methods either return or throw a CrmTransientException (try again later) or a CrmPermanentException (a person must look). */
interface Adapter
{
    /** Copies the lead and returns the other tool's id for it (shown in the log). @param array<string,string> $secrets */
    public function push(Lead $lead, array $secrets): string;

    /** Checks the saved details without sending any lead. Returns a short sentence saying what was reached. @param array<string,string> $secrets */
    public function test(array $secrets): string;
}
