{{-- Email to a lead. Says exactly what happened to each message; replies go to the sender's own inbox, not into Routewise. --}}
@php($emails = $lead->messages->where('channel', 'email'))
@php($canEmail = \App\Actions\Leads\SendLeadEmail::canEmail($lead))
@php($delivers = \App\Actions\Leads\SendLeadEmail::delivers())
<section class="panel mb-3" id="email">
    <div class="panel-head"><div><h2>Email</h2><div class="sub">Customer replies appear here only when forwarded to the inbound address. Routewise does not read mailboxes.</div></div></div>
    <div class="panel-body">
        @unless($delivers)
            <div class="notice mb-3 fs-sm">The mail service is set to "{{ config('mail.default') }}", which sends nothing. An email written here is recorded on the lead and marked not delivered.</div>
        @endunless
        @foreach($emails as $m)
            <div class="mb-3 pb-3 border-bottom fs-sm">
                <div class="d-flex justify-content-between gap-2"><b>{{ $m->subject }}</b>
                    <span class="tag {{ ['sent' => 'ok', 'failed' => 'bad', 'recorded' => 'warn', 'received' => 'info'][$m->status] ?? '' }}">{{ ['sent' => 'Handed to the mail service', 'failed' => 'Failed', 'recorded' => 'Recorded, not delivered', 'received' => 'Received from the customer'][$m->status] ?? $m->status }}</span></div>
                <div class="text-muted-2">{{ $m->sender }} · {{ $m->created_at->format('j M Y, H:i') }}</div>
                <div class="mt-1" style="white-space:pre-wrap">{{ \Illuminate\Support\Str::limit($m->body, 400) }}</div>
                @if($m->error)<div class="text-danger mt-1">{{ $m->error }}</div>@endif
            </div>
        @endforeach
        @if(auth()->user()->canAct())
            @if($canEmail)
                @php($draft = session('draft.channel') === 'email' ? session('draft') : null)
                @include('leads.partials.draft-notice', ['draft' => $draft])
                <form method="post" action="{{ route('leads.email', $lead) }}" class="d-grid gap-2" novalidate>
                    @csrf
                    <div class="fs-sm text-muted-2">To {{ $lead->email }}</div>
                    <input class="form-control form-control-sm @error('subject') is-invalid @enderror" name="subject" maxlength="150" placeholder="Subject" value="{{ old('subject', $draft['subject'] ?? '') }}" aria-label="Subject" required>@error('subject')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <textarea class="form-control form-control-sm @error('body') is-invalid @enderror" name="body" rows="5" maxlength="5000" placeholder="Write the email" aria-label="Email text" required>{{ old('body', $draft['body'] ?? '') }}</textarea>@error('body')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div><button class="btn btn-outline-secondary btn-sm" type="submit">Send email</button></div>
                </form>
                <form method="post" action="{{ route('leads.draft', $lead) }}" class="mt-2">@csrf<input type="hidden" name="channel" value="email"><button class="btn btn-link btn-sm p-0" type="submit">Suggest a draft</button><span class="fs-sm text-muted-2 ms-2">Nothing is sent until you press Send.</span></form>
            @else
                <p class="fs-sm text-muted-2 mb-0">{{ $lead->consent === false ? 'This lead did not agree to be contacted.' : 'This lead has no usable email address, or is spam, held or a duplicate.' }}</p>
            @endif
        @endif
    </div>
</section>
