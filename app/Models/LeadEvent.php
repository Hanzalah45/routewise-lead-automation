<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeadEvent extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['meta' => 'array', 'created_at' => 'datetime'];
    }

    /** The sentence in the reader's language when the program wrote it with Say, else the stored text. */
    public function text(): string
    {
        $say = $this->meta['say'] ?? null;

        return is_array($say) ? \App\Support\Say::fromArray($say)->render() : (string) $this->message;
    }

    /** The plain-language version used on the Today and lead screens: HumanEvent softens English lines, a translated line is shown as it is. */
    public function friendly(): string
    {
        return is_array($this->meta['say'] ?? null) && app()->getLocale() !== 'en' ? $this->text() : \App\Support\HumanEvent::text((string) $this->message);
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }
}
