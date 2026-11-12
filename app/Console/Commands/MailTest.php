<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/** Sends one plain test email so the operator can prove real delivery works before any pilot. */
class MailTest extends Command
{
    protected $signature = 'routewise:mail-test {to : Address that should receive the test email}';

    protected $description = 'Send one test email with the current mail settings';

    public function handle(): int
    {
        $mailer = (string) config('mail.default');
        if (in_array($mailer, ['log', 'array'], true)) {
            $this->error("MAIL_MAILER is '{$mailer}': mail is only written to a log, nothing would reach an inbox. Set it to smtp (see docs/PILOT-LAUNCH.md).");

            return self::FAILURE;
        }

        try {
            Mail::raw('This is a test email from Routewise. If you can read it, sending works.', fn ($m) => $m->to($this->argument('to'))->subject('Routewise test email'));
        } catch (\Throwable $e) {
            $this->error('Sending failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Sent through '{$mailer}' from ".config('mail.from.address').'. Check the inbox (and spam) of '.$this->argument('to').'.');

        return self::SUCCESS;
    }
}
