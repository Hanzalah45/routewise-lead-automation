{{-- The lead-response simulation. Server-rendered as a finished example so it reads without JavaScript; resources/js/room.js takes it over. --}}
<div class="room" data-room data-state="late" role="group" aria-labelledby="room-title">
    <div class="room-bar">
        <div>
            <p class="room-eyebrow" id="room-title"><span class="room-dot" aria-hidden="true"></span>Simulation <span>made-up lead, product-default deadline</span></p>
        </div>
        <div class="room-scenes" role="radiogroup" aria-label="Choose a kind of business">
            <button type="button" role="radio" aria-checked="true" data-room-scene="clinic">Clinic</button>
            <button type="button" role="radio" aria-checked="false" data-room-scene="home">Home services</button>
            <button type="button" role="radio" aria-checked="false" data-room-scene="salon">Salon</button>
            <button type="button" role="radio" aria-checked="false" data-room-scene="property">Property</button>
        </div>
    </div>

    <div class="room-grid">
        <div class="room-lead has-score">
            <p class="room-label" data-room-via>Website form</p>
            <p class="room-name" data-room-lead>Dana R.</p>
            <p class="room-msg" data-room-message>“Hi, I’d like a consultation for dental implants. Can I come in this week?”</p>
            <div class="room-why">
                <p class="room-label">Why this score</p>
                <ul data-room-reasons>
                    <li><span>Asks for an appointment</span><b>+30</b></li>
                    <li><span>Wants it this week</span><b>+25</b></li>
                    <li><span>Gave a phone number</span><b>+20</b></li>
                    <li><span>Inside the service area</span><b>+15</b></li>
                </ul>
                <p class="room-total"><span>Score</span><b data-room-score>90 · Hot</b></p>
            </div>
            <p class="room-label mt-3">Owner</p>
            <p class="room-owner" data-room-owner>Marcus, practice manager</p>
        </div>

        <div class="room-clock">
            <div class="room-ring">
                <svg viewBox="0 0 120 120" width="100%" height="100%" aria-hidden="true" focusable="false">
                    <circle class="room-track" cx="60" cy="60" r="52" fill="none" stroke-width="5"/>
                    <circle class="room-arc" data-room-ring cx="60" cy="60" r="52" fill="none" stroke-width="5" stroke-linecap="round" transform="rotate(-90 60 60)" stroke-dasharray="326.7" stroke-dashoffset="0"/>
                </svg>
                <div class="room-readout">
                    <span class="room-time" data-room-time aria-hidden="true">05:00</span>
                    <span class="room-unit">to first reply</span>
                </div>
            </div>
            <p class="room-caption" data-room-caption>Answered late. The miss stays on the record.</p>
            <div class="room-actions">
                <button type="button" class="room-btn room-btn-main" data-room-run hidden>Run the demo</button>
                <button type="button" class="room-btn" data-room-reply disabled hidden>Reply</button>
                <button type="button" class="room-btn room-btn-quiet" data-room-reset hidden>Reset</button>
            </div>
            <p class="room-hint">Do nothing and watch what happens when nobody answers.</p>
        </div>

        <div class="room-record">
            <p class="room-label">The record</p>
            <ol class="room-log" data-room-log>
                <li class="room-ev is-in"><span class="room-ev-t">00:00</span><div><b>Received</b><span>Website form. Signature checked, duplicates linked.</span></div></li>
                <li class="room-ev is-in"><span class="room-ev-t">00:01</span><div><b>Scored 90, Hot</b><span>4 rules fired. The reasons are kept on the lead.</span></div></li>
                <li class="room-ev is-in is-ok"><span class="room-ev-t">00:02</span><div><b>Routed to Priya, front desk</b><span>Chosen by area and today’s capacity. Deadline 05:00.</span></div></li>
                <li class="room-ev is-in is-bad"><span class="room-ev-t">05:02</span><div><b>Deadline missed</b><span>Recorded on the lead. Priya and the managers you chose are alerted: email, and Slack or WhatsApp where connected.</span></div></li>
                <li class="room-ev is-in is-warn"><span class="room-ev-t">05:02</span><div><b>Escalated to Marcus, practice manager</b><span>A fresh deadline starts. The miss stays on the record even if the reply comes late.</span></div></li>
            </ol>
        </div>
    </div>
    <p class="room-live visually-hidden" data-room-live aria-live="polite"></p>
    <p class="room-foot">Simulation with made-up names and example points. In the product every score rule, deadline and working-hours window is yours to change. The real record is shown further down.</p>
</div>
