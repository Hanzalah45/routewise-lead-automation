<?php

namespace App\Support;

use App\Models\Message;

/**
 * What a message on a lead's timeline really is, in plain words, so a failed send never looks like a delivered one and an automatic reply
 * never looks like a person writing. Used wherever a message is shown.
 *
 * Who:    the customer, an automatic reply, or the person who wrote it.
 * State:  Not sent (with the reason), Recorded only (nothing left Routewise), Sent, Delivered, Read.
 *         "Sent" is not proof it arrived; only "Delivered" and "Read" come from WhatsApp itself.
 */
class MessageStates
{
    /** @return array{who:string,channel:string,state:?string,tone:string,problem:bool,automatic:bool} tone is ok, warn, late or neutral */
    public static function describe(Message $m): array
    {
        $channel = $m->channel === 'whatsapp' ? 'WhatsApp' : ucfirst((string) $m->channel);

        if ($m->direction === 'in') {
            return ['who' => ($m->sender ?: 'The customer').' wrote', 'channel' => $channel, 'state' => null, 'tone' => 'neutral', 'problem' => false, 'automatic' => false];
        }

        $automatic = $m->kind === 'auto';
        $who = $automatic ? 'Automatic reply' : ($m->sender ?: 'A teammate');
        [$state, $tone, $problem] = match ((string) $m->status) {
            'failed' => ['Not sent'.(filled($m->error) ? ': '.rtrim((string) $m->error, '.') : ''), 'late', true],
            'recorded' => [$m->channel === 'email' ? 'Recorded only: nothing left Routewise because email sending is switched off' : 'Recorded only: nothing was sent to WhatsApp (practice mode)', 'warn', true],
            'sent' => [$m->channel === 'email' ? 'Handed to the mail service (not proof it arrived)' : 'Sent to WhatsApp (not yet delivered)', 'neutral', false],
            'delivered' => ['Delivered', 'ok', false],
            'read' => ['Read by the customer', 'ok', false],
            default => [ucfirst((string) $m->status), 'neutral', false],
        };

        return ['who' => $who, 'channel' => $channel, 'state' => $state, 'tone' => $tone, 'problem' => $problem, 'automatic' => $automatic];
    }

    /** One line for a timeline: "Ana · WhatsApp · Delivered". */
    public static function line(Message $m): string
    {
        $d = self::describe($m);

        return collect([$d['who'], $d['channel'], $d['state']])->filter()->implode(' · ');
    }
}
