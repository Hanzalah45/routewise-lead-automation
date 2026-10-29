<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A message from the public contact form. Not workspace-scoped: it comes from people who are not customers yet. */
class ContactRequest extends Model
{
    public const INTERESTS = ['demo' => 'Book a demo', 'question' => 'Ask a question', 'paid_plans' => 'Paid plans'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['consented_at' => 'datetime', 'handled_at' => 'datetime'];
    }
}
