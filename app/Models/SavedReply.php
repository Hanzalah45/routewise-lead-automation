<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Wording a workspace uses again and again. It only fills the normal email or WhatsApp form; nothing is ever sent by choosing one. */
class SavedReply extends Model
{
    use \App\Models\Concerns\BelongsToWorkspace;

    public const MAX_PER_WORKSPACE = 100;
    public const BODY_MAX = 1000;
    public const CHANNELS = ['any' => 'Email and WhatsApp', 'email' => 'Email only', 'whatsapp' => 'WhatsApp only'];
    /** The fields a person may put in the text, each filled in from the lead, the signed-in person and the workspace when it is used. */
    public const FIELDS = [
        'first_name' => "The lead's first name (or \"there\" if unknown)",
        'name' => "The lead's full name",
        'my_name' => 'Your first name',
        'business' => 'Your business name',
    ];

    protected $guarded = [];

    /** Replies a person may pick for a channel. */
    public function scopeForChannel($query, string $channel)
    {
        return $query->whereIn('channel', ['any', $channel]);
    }
}
