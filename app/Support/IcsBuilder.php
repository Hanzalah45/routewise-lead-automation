<?php

namespace App\Support;

use App\Models\Meeting;

/**
 * One meeting as an iCalendar (RFC 5545) file a person can open in Google Calendar, Outlook or Apple Calendar. This is a file download, not a
 * calendar sync: changing the meeting later does not update a copy already imported. Text values are escaped and cannot add properties.
 */
class IcsBuilder
{
    public function build(Meeting $m, string $host): string
    {
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Routewise//Meetings//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:'.$m->uuid.'@'.$this->clean($host),
            'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
            'DTSTART:'.$m->starts_at->copy()->utc()->format('Ymd\THis\Z'),
            'DTEND:'.$m->ends_at->copy()->utc()->format('Ymd\THis\Z'),
            'SUMMARY:'.$this->text($m->title),
            'STATUS:'.($m->status === 'cancelled' ? 'CANCELLED' : 'CONFIRMED'),
            'SEQUENCE:'.(int) $m->reschedules,
        ];
        if (filled($m->location)) {
            $lines[] = 'LOCATION:'.$this->text($m->location);
        }
        if (filled($m->notes)) {
            $lines[] = 'DESCRIPTION:'.$this->text($m->notes);
        }
        array_push($lines, 'END:VEVENT', 'END:VCALENDAR');

        return implode("\r\n", array_map([$this, 'fold'], $lines))."\r\n";
    }

    /**
     * A calendar feed: many meetings in one file that a calendar app fetches again and again by its address ("subscribe to a calendar").
     * Each meeting is labelled with the person it is with and links back to the lead. A cancelled meeting stays in the file as CANCELLED so the
     * subscriber's calendar removes it.
     *
     * @param  iterable<Meeting>  $meetings
     */
    public function feed(iterable $meetings, string $host, string $calendarName): string
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Routewise//Meetings//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:'.$this->text($calendarName),
            'REFRESH-INTERVAL;VALUE=DURATION:PT1H', 'X-PUBLISHED-TTL:PT1H'];
        foreach ($meetings as $m) {
            $who = $m->relationLoaded('lead') && $m->lead ? ' · '.$m->lead->fullName() : '';
            $lines[] = 'BEGIN:VEVENT';
            array_push($lines,
                'UID:'.$m->uuid.'@'.$this->clean($host),
                'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
                'DTSTART:'.$m->starts_at->copy()->utc()->format('Ymd\THis\Z'),
                'DTEND:'.$m->ends_at->copy()->utc()->format('Ymd\THis\Z'),
                'SUMMARY:'.$this->text($m->title.$who),
                'STATUS:'.($m->status === 'cancelled' ? 'CANCELLED' : 'CONFIRMED'),
                'SEQUENCE:'.(int) $m->reschedules);
            if (filled($m->location)) {
                $lines[] = 'LOCATION:'.$this->text($m->location);
            }
            if ($m->relationLoaded('lead') && $m->lead) {
                $lines[] = 'URL:'.route('leads.show', $m->lead->uuid);
            }
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map([$this, 'fold'], $lines))."\r\n";
    }

    /** Backslash, semicolon, comma and line breaks are escaped as the format requires. */
    private function text(string $value): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\;', '\,', '\n', '\n', '\n'], $value);
    }

    private function clean(string $host): string
    {
        return preg_replace('/[^A-Za-z0-9.\-]/', '', $host) ?: 'routewise';
    }

    /** Lines longer than 75 octets are folded with CRLF and a space, without cutting a multi-byte character. */
    private function fold(string $line): string
    {
        $out = '';
        $limit = 75;
        while (strlen($line) > $limit) {
            $cut = $limit;
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
                $cut--;
            }
            $out .= substr($line, 0, $cut)."\r\n ";
            $line = substr($line, $cut);
            $limit = 74;   // continuation lines carry the leading space, so they hold one octet less
        }

        return $out.$line;
    }
}
