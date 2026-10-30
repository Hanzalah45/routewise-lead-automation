<?php

namespace App\Services\Ai;

/** Writes a draft reply for a person to read, change and send. A draft is never sent by the provider or by Routewise. */
interface ReplyDraftProvider
{
    /**
     * @param  array<string,mixed>  $input  lead facts, recent replies, channel ('email'|'whatsapp'), sender (the person who will send it), brand
     * @return array{subject:?string, body:string}
     */
    public function draft(array $input): array;

    /** Shown beside every draft, for example "Template (not AI)" or "Anthropic claude-haiku-5-5". */
    public function label(): string;

    public function isAi(): bool;
}
