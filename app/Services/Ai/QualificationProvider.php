<?php

namespace App\Services\Ai;

/** Reads a lead's message (and any replies) and returns intent, urgency and a suggested next step. */
interface QualificationProvider
{
    /**
     * @param  array{name:string,company:?string,job_title:?string,country:?string,message:?string,tier:string,score:int,replies:list<string>}  $input
     * @return array<string,mixed> raw answer, normalised by LeadQualifier
     */
    public function qualify(array $input): array;

    /** Shown in the UI next to every result, for example "Rule-based (not AI)" or "OpenAI gpt-4o-mini". */
    public function label(): string;

    public function isAi(): bool;
}
