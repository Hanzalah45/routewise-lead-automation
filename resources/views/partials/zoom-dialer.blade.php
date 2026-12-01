{{-- The Zoom Phone dialer inside HizFlow (Zoom's "Smart Embed" iframe). Shown only when the workspace turned it on, Zoom is connected and the person may act.
     HizFlow puts a number into the dialer with postMessage and listens to its call events, accepting messages only from Zoom's own origin.
     Message names are from Zoom's Smart Embed guide; they have not yet been exercised against a live Zoom account. --}}
@auth
@php($tw = $tw ?? false)
@if(\App\Support\CallSettings::embeddedDialer() && \App\Services\Calls\ZoomConnection::isConnected() && auth()->user()->canAct())
<style>
.zdial { position: fixed; inset-inline-end: 16px; bottom: 16px; z-index: 1040; display: flex; flex-direction: column; align-items: flex-end; gap: 8px; }
.zdial-panel { width: 360px; max-width: calc(100vw - 32px); border-radius: 12px; overflow: hidden; }
@if(! $tw).zdial-panel { background: #fff; border: 1px solid #d9dee8; box-shadow: 0 12px 32px rgba(10, 23, 51, .18); }@endif
.zdial:not(.open) .zdial-panel { position: absolute; top: 0; visibility: hidden; pointer-events: none; }
.zdial-panel iframe { display: block; width: 100%; height: 600px; max-height: calc(100vh - 140px); border: 0; }
.zdial-note { padding: 8px 12px; }
@if(! $tw).zdial-note { border-top: 1px solid #eef0f5; }@endif
@media (max-width: 767px) { .zdial { bottom: 76px; } }
</style>
<div class="zdial" id="zdial" role="complementary" aria-label="{{ __('Zoom Phone dialer') }}">
    <div class="zdial-panel{{ $tw ? ' border border-line bg-surface shadow-pop' : '' }}">
        <iframe id="zoom-embeddable-phone-iframe" title="{{ __('Zoom Phone dialer') }}" src="https://applications.zoom.us/integration/phone/embeddablephone/home" allow="clipboard-read; clipboard-write https://applications.zoom.us"></iframe>
        <div class="zdial-note {{ $tw ? 'border-t border-line text-[12px] text-ink-3' : 'fs-xs text-muted-2' }}">{{ __('Sign in to Zoom inside the dialer. Audio runs through the Zoom desktop app, which must be signed in too.') }}</div>
    </div>
    <button type="button" class="{{ $tw ? 'inline-flex h-10 items-center gap-1.5 rounded-full bg-accent px-4 text-[13.5px] font-medium text-accent-ink shadow-pop' : 'btn btn-primary btn-sm shadow' }}" id="zdial-toggle" aria-expanded="false" aria-controls="zdial">@unless($tw)<i class="bi bi-telephone me-1"></i>@endunless<span id="zdial-status">{{ __('Dialer') }}</span></button>
</div>
<script nonce="{{ $cspNonce ?? '' }}">
(() => {
    const ORIGIN = 'https://applications.zoom.us';
    const dock = document.getElementById('zdial'), frame = document.getElementById('zoom-embeddable-phone-iframe');
    const status = document.getElementById('zdial-status'), toggle = document.getElementById('zdial-toggle');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    let ready = false; const waiting = [];
    const post = (type, data) => frame.contentWindow.postMessage({ type, data }, ORIGIN);
    const whenReady = (fn) => (ready ? fn() : waiting.push(fn));
    const setOpen = (open) => { dock.classList.toggle('open', open); toggle.setAttribute('aria-expanded', String(open)); };
    const label = (text) => { status.textContent = text; };

    // The frame's load event fires before Zoom's widget has started listening, and a message sent too early is lost. Zoom gives no ready signal
    // for the iframe form, so messages wait a few seconds after the load event. (Seen live: a press right after the page opened did nothing.)
    const WIDGET_START_MS = 4000;
    frame.addEventListener('load', () => {
        setTimeout(() => {
            ready = true;
            // HizFlow gets calls, recordings and logs from the Zoom account itself, so the widget is asked not to log or search on its own.
            post('zp-init-config', { enableSavingLog: false, enableAutoLog: false, enableContactSearching: false, enableContactMatching: false, enableAISummary: false, disableInactiveTabCallEvent: true });
            waiting.splice(0).forEach((fn) => fn());
        }, WIDGET_START_MS);
    });

    toggle.addEventListener('click', () => setOpen(! dock.classList.contains('open')));

    // Only Zoom's own frame may talk to the page.
    window.addEventListener('message', (e) => {
        if (e.origin !== ORIGIN || e.source !== frame.contentWindow || ! e.data || typeof e.data.type !== 'string') return;
        const d = e.data.data ?? {};
        switch (e.data.type) {
            case 'zp-call-ringing-event': label(d.direction === 'inbound' ? 'Incoming call' : 'Ringing…'); if (d.direction === 'inbound') setOpen(true); break;
            case 'zp-call-connected-event': label('On a call'); break;
            case 'zp-call-ended-event': label('Call ended' + (d.result ? ' (' + String(d.result).replace(/[^a-z ]/gi, '') + ')' : '')); setTimeout(() => label('Dialer'), 6000); break;
            default: break;
        }
    });

    // A "Call here" button carries the number and the address that records who pressed it.
    document.addEventListener('click', (e) => {
        const button = e.target.closest('[data-dial-number]');
        if (! button) return;
        e.preventDefault();
        const number = button.dataset.dialNumber;
        setOpen(true);
        if (button.dataset.dialUrl) {
            fetch(button.dataset.dialUrl, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' } }).catch(() => {});
        }
        whenReady(() => post('zp-make-call', { number, autoDial: true }));
    });
})();
</script>
@endif
@endauth
