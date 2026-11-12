<?php

namespace App\Services\Leads\Meta;

class MetaGraphException extends \RuntimeException
{
    /** @param  bool  $transient  true when trying again later may work; false when the owner has to fix the connection */
    public function __construct(string $message, public readonly bool $transient, int $code = 0)
    {
        parent::__construct($message, $code);
    }
}
