<?php

namespace App\Services\Integrations;

use App\Models\Setting;
use App\Services\Connectors\SafeUrl;
use App\Support\CurrentWorkspace;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;

/**
 * A workspace's own email account (SMTP). When one is saved, emails to its leads, booking emails and alerts leave through it, from the
 * company's own address. Account emails (confirm your address, reset a password, invitations) always use the platform's service.
 *
 * The server name is typed by a customer and HizFlow's own server connects to it, so it must be a public host on a mail port: the same
 * rule as for web addresses (SafeUrl), checked when saved and again before every send. The password is stored encrypted.
 */
class WorkspaceMail
{
    public const PORTS = [465, 587, 2525];

    private const KEYS = ['mail.host', 'mail.port', 'mail.username', 'mail.password', 'mail.from_address', 'mail.from_name'];

    public static function configured(): bool
    {
        return ! config('routewise.public_demo') && filled(Setting::get('mail.host')) && filled(Setting::get('mail.from_address')) && self::password() !== null;
    }

    /** Whether the platform's own mail service really delivers (account emails depend on this alone). */
    public static function platformDelivers(): bool
    {
        return ! in_array((string) config('mail.default'), ['log', 'array', 'null'], true);
    }

    /** Whether an email of this workspace to a lead or a team member would really leave. */
    public static function delivers(): bool
    {
        return self::configured() || self::platformDelivers();
    }

    /** @return array{host:?string,port:int,username:?string,from_address:?string,from_name:?string} what the settings form shows; never the password */
    public static function settings(): array
    {
        return [
            'host' => Setting::get('mail.host'), 'port' => (int) (Setting::get('mail.port') ?: 587), 'username' => Setting::get('mail.username'),
            'from_address' => Setting::get('mail.from_address'), 'from_name' => Setting::get('mail.from_name'),
        ];
    }

    private static function password(): ?string
    {
        $stored = Setting::get('mail.password');
        if (blank($stored)) {
            return null;
        }
        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return null;
        }
    }

    /** @return string|null why this server may not be used */
    public static function problem(string $host, int $port): ?string
    {
        if (! in_array($port, self::PORTS, true)) {
            return 'Use port 587, 465 or 2525.';
        }
        if (! preg_match('/^[a-z0-9]([a-z0-9\-.]*[a-z0-9])?\.[a-z]{2,}$/i', $host)) {
            return 'Write the server name only, for example smtp.your-provider.com.';
        }

        return SafeUrl::problem('https://'.$host);
    }

    public static function save(string $host, int $port, string $username, ?string $password, string $fromAddress, ?string $fromName): void
    {
        Setting::put('mail.host', strtolower($host));
        Setting::put('mail.port', (string) $port);
        Setting::put('mail.username', $username);
        Setting::put('mail.from_address', $fromAddress);
        Setting::put('mail.from_name', $fromName);
        if (filled($password)) {
            Setting::put('mail.password', Crypt::encryptString($password));
        }
    }

    public static function disconnect(): void
    {
        foreach (self::KEYS as $key) {
            Setting::put($key, null);
        }
    }

    /** The address emails are written from. */
    public static function fromAddress(): string
    {
        return self::configured() ? (string) Setting::get('mail.from_address') : (string) config('mail.from.address');
    }

    /** Start an email of this workspace: through the company's own account when one is saved, else the platform's service. */
    public static function to(mixed $address): \Illuminate\Mail\PendingMail
    {
        return self::configured() ? self::mailer()->to($address) : Mail::to($address);
    }

    /** The mailer to send this workspace's email with. */
    public static function mailer(): Mailer
    {
        if (! self::configured()) {
            return Mail::mailer();
        }
        $s = self::settings();
        // Checked again at the moment of sending: a name that now points into a private network is refused, and nothing is sent another way.
        if ($why = self::problem((string) $s['host'], $s['port'])) {
            throw new \RuntimeException('Your email server is not allowed: '.$why);
        }
        $name = 'workspace_'.(app(CurrentWorkspace::class)->id() ?? 0);
        config(["mail.mailers.{$name}" => [
            'transport' => 'smtp', 'host' => $s['host'], 'port' => $s['port'], 'username' => $s['username'], 'password' => self::password(),
            'scheme' => $s['port'] === 465 ? 'smtps' : 'smtp', 'require_tls' => true, 'timeout' => 10,
            'from' => ['address' => $s['from_address'], 'name' => $s['from_name'] ?: config('mail.from.name')],
        ]]);
        Mail::purge($name);

        return Mail::mailer($name);
    }
}
