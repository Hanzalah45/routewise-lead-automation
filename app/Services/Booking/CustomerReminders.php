<?php

namespace App\Services\Booking;

use App\Models\Meeting;

/** Run by the scheduler, inside one workspace. A customer who booked on the page gets one email reminder about a day before, and again if the visit is moved. */
class CustomerReminders
{
    public const HOURS_AHEAD = 24;

    public function __construct(private readonly CustomerMail $mail) {}

    /** The meetings that need a reminder now. A booking made only a couple of hours ago already has its confirmation, so it is not reminded. */
    public static function due()
    {
        return Meeting::where('status', 'scheduled')->where('booked_via', 'page')->whereNull('customer_reminded_at')
            ->where('starts_at', '>', now())->where('starts_at', '<=', now()->addHours(self::HOURS_AHEAD))->where('created_at', '<=', now()->subHours(2));
    }

    public function run(): int
    {
        $count = 0;
        self::due()->with(['lead', 'owner'])->limit(200)->get()->each(function (Meeting $m) use (&$count) {
            $m->update(['customer_reminded_at' => now()]);
            if ($m->lead && $this->mail->reminder($m, $m->lead)) {
                $count++;
            }
        });

        return $count;
    }
}
