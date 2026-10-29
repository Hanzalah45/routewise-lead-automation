<?php

namespace App\Actions\Site;

use App\Models\ContactRequest;
use App\Notifications\ContactRequestReceived;
use Illuminate\Support\Facades\Notification;

class SubmitContactRequest
{
    /** @param  array<string,mixed>  $data  validated form input */
    public function handle(array $data, ?string $ip): ContactRequest
    {
        // The same person pressing send twice (or a retry after a slow response) is stored once.
        $duplicate = ContactRequest::where('email', $data['email'])->where('message', $data['message'])->where('created_at', '>=', now()->subMinutes(10))->first();
        if ($duplicate) {
            return $duplicate;
        }

        $request = ContactRequest::create([
            'name' => trim($data['name']), 'email' => $data['email'], 'company' => $data['company'] ?? null, 'team_size' => $data['team_size'] ?? null,
            'interest' => $data['interest'], 'message' => trim($data['message']), 'consented_at' => now(),
            'ip_hash' => $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null,
        ]);

        if ($to = config('site.contact_email')) {
            Notification::route('mail', $to)->notify(new ContactRequestReceived($request));
        }

        return $request;
    }
}
