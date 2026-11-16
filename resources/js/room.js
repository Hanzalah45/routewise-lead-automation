// The "control room" on the home page: a small, honest simulation of what happens to one new lead.
// Everything here is made-up demo data and says so on the page. The deadline is the product's default for a hot lead (5 minutes);
// the clock runs 25 times faster than real time so a visitor can watch a missed deadline in about twelve seconds.
// No inline scripts and no HTML strings: text nodes only. The server renders a finished example first, so the page reads fine without JavaScript.

const SPEED = 25;          // simulated seconds per real second
const WINDOW = 300;        // first-response deadline for a hot lead, in simulated seconds
const START_AT = 2;        // the lead is received at 00:00, scored at 00:01, routed (clock starts) at 00:02

const SCENES = {
    clinic: {
        via: 'Website form',
        name: 'Dana R.',
        message: '“Hi, I’d like a consultation for dental implants. Can I come in this week?”',
        reasons: [['Asks for an appointment', 30], ['Wants it this week', 25], ['Gave a phone number', 20], ['Inside the service area', 15]],
        owner: 'Priya, front desk',
        backup: 'Marcus, practice manager',
    },
    home: {
        via: 'Website form',
        name: 'Tom K.',
        message: '“Water is leaking under the kitchen sink. Can someone come today?”',
        reasons: [['Emergency wording', 35], ['Needs it today', 30], ['Address inside the service area', 15], ['Gave a phone number', 10]],
        owner: 'Jo, dispatch',
        backup: 'Sam, on-call lead',
    },
    salon: {
        via: 'Instagram link form',
        name: 'Nadia A.',
        message: '“Do you have a bridal package for 12 March? How much for four people?”',
        reasons: [['Asks about a package', 25], ['Gave a date', 25], ['Asked the price', 15], ['Group booking', 10]],
        owner: 'Mira, reception',
        backup: 'Leila, salon manager',
    },
    property: {
        via: 'WhatsApp click-to-chat',
        name: 'Omar S.',
        message: '“Is the two-bedroom on Palm Street still available? I can view it tomorrow.”',
        reasons: [['Asks if it is available', 25], ['Offers a viewing tomorrow', 30], ['Reached out on WhatsApp', 15]],
        owner: 'Hana, agent',
        backup: 'Karim, team lead',
    },
};

const root = document.querySelector('[data-room]');
if (root) {
    const $ = (sel) => root.querySelector(sel);
    const el = {
        pills: Array.from(root.querySelectorAll('[data-room-scene]')),
        card: $('.room-lead'),
        lead: $('[data-room-lead]'),
        via: $('[data-room-via]'),
        message: $('[data-room-message]'),
        reasons: $('[data-room-reasons]'),
        score: $('[data-room-score]'),
        owner: $('[data-room-owner]'),
        log: $('[data-room-log]'),
        time: $('[data-room-time]'),
        caption: $('[data-room-caption]'),
        ring: $('[data-room-ring]'),
        live: $('[data-room-live]'),
        run: $('[data-room-run]'),
        reply: $('[data-room-reply]'),
        reset: $('[data-room-reset]'),
    };
    const C = 2 * Math.PI * 52;
    const fmt = (s) => {
        s = Math.max(0, Math.round(s));
        return String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
    };

    let scene = SCENES.clinic;
    let timer = null;
    let phase = 'idle';          // idle | intake | running | answered | late | open
    let windowNo = 1;
    let windowStart = 0;
    const delays = [];

    const setState = (state, caption, announce) => {
        root.dataset.state = state;
        el.caption.textContent = caption;
        if (announce) el.live.textContent = announce;
    };
    const setClock = (left) => {
        el.time.textContent = fmt(left);
        el.ring.setAttribute('stroke-dasharray', String(C));
        el.ring.setAttribute('stroke-dashoffset', String(C * (1 - Math.max(0, left) / WINDOW)));
    };
    const addLog = (t, title, text, tone) => {
        const li = document.createElement('li');
        li.className = 'room-ev' + (tone ? ' is-' + tone : '');
        const time = document.createElement('span');
        time.className = 'room-ev-t';
        time.textContent = fmt(t);
        const body = document.createElement('div');
        const h = document.createElement('b');
        h.textContent = title;
        body.append(h);
        if (text) {
            const p = document.createElement('span');
            p.textContent = text;
            body.append(p);
        }
        li.append(time, body);
        el.log.append(li);
        requestAnimationFrame(() => li.classList.add('is-in'));
    };
    const clearTimers = () => {
        clearInterval(timer);
        timer = null;
        delays.splice(0).forEach(clearTimeout);
    };

    const paintScene = () => {
        el.via.textContent = scene.via;
        el.lead.textContent = scene.name;
        el.message.textContent = scene.message;
        el.reasons.replaceChildren(...scene.reasons.map(([why, pts]) => {
            const li = document.createElement('li');
            const a = document.createElement('span');
            a.textContent = why;
            const b = document.createElement('b');
            b.textContent = '+' + pts;
            li.append(a, b);
            return li;
        }));
        const total = scene.reasons.reduce((n, r) => n + r[1], 0);
        el.score.textContent = String(total) + ' · Hot';
        el.owner.textContent = '';
    };

    const reset = () => {
        clearTimers();
        phase = 'idle';
        windowNo = 1;
        el.card.classList.remove('has-score');
        el.log.replaceChildren();
        paintScene();
        el.owner.textContent = 'Not routed yet';
        setClock(WINDOW);
        setState('idle', 'Press “Run the demo” to receive a lead.', '');
        el.run.disabled = false;
        el.run.textContent = 'Run the demo';
        el.reply.disabled = true;
    };
    const finished = () => {
        el.run.disabled = false;
        el.run.textContent = 'Run again';
    };

    const nowSim = () => (windowNo === 1 ? START_AT : START_AT + WINDOW) + Math.min(WINDOW, (performance.now() - windowStart) / 1000 * SPEED);
    const leftSim = () => WINDOW - (performance.now() - windowStart) / 1000 * SPEED;

    const startWindow = (ownerName) => {
        phase = 'running';
        windowStart = performance.now();
        el.owner.textContent = ownerName;
        el.reply.disabled = false;
        el.reply.textContent = 'Reply as ' + ownerName.split(',')[0];
        setState('running', 'Clock running. Reply, or do nothing and watch.', 'First-response clock started for ' + ownerName + '.');
        timer = setInterval(tick, 100);
    };

    const tick = () => {
        const left = leftSim();
        if (left <= 0) return expire();
        setClock(left);
        if (left < WINDOW * 0.4 && root.dataset.state === 'running') setState('warn', 'Less than two minutes left.', '');
    };

    const expire = () => {
        clearTimers();
        el.reply.disabled = true;
        setClock(0);
        if (windowNo === 1) {
            addLog(START_AT + WINDOW, 'Deadline missed', 'Recorded on the lead. ' + scene.owner.split(',')[0] + ' and the managers you chose are alerted: email, and Slack or WhatsApp where connected.', 'bad');
            setState('breached', 'Deadline missed. The lead moves on.', 'Deadline missed. The lead is being reassigned.');
            delays.push(setTimeout(() => {
                windowNo = 2;
                addLog(START_AT + WINDOW, 'Escalated to ' + scene.backup, 'A fresh deadline starts. The miss stays on the record even if the reply comes late.', 'warn');
                setClock(WINDOW);
                startWindow(scene.backup);
            }, 1400));
        } else {
            phase = 'open';
            addLog(START_AT + WINDOW * 2, 'Still unanswered', 'The lead stays flagged on the manager’s list until someone replies.', 'bad');
            setState('breached', 'Still unanswered. It stays flagged for a manager.', 'The second deadline also passed. The lead stays flagged.');
            finished();
        }
    };

    const run = () => {
        reset();
        phase = 'intake';
        el.run.disabled = true;
        el.owner.textContent = 'Routing…';
        setState('idle', 'A lead has just arrived.', 'A new lead arrived.');
        addLog(0, 'Received', scene.via + '. Signature checked, duplicates linked.', '');
        delays.push(setTimeout(() => {
            addLog(1, 'Scored ' + el.score.textContent.replace(' · ', ', '), scene.reasons.length + ' rules fired. The reasons are kept on the lead.', '');
            el.card.classList.add('has-score');
        }, 700));
        delays.push(setTimeout(() => {
            addLog(START_AT, 'Routed to ' + scene.owner, 'Chosen by area and today’s capacity. Deadline 05:00.', 'ok');
            setClock(WINDOW);
            startWindow(scene.owner);
        }, 1400));
    };

    const reply = () => {
        if (phase !== 'running') return;
        const at = nowSim();
        const took = at - (windowNo === 1 ? START_AT : START_AT + WINDOW);
        clearTimers();
        const who = (windowNo === 1 ? scene.owner : scene.backup).split(',')[0];
        phase = windowNo === 1 ? 'answered' : 'late';
        el.reply.disabled = true;
        if (windowNo === 1) {
            addLog(at, 'First reply by ' + who, 'Answered in ' + fmt(took) + '. Inside the deadline.', 'ok');
            setState('answered', 'Answered in ' + fmt(took) + ', on time.', 'Answered on time by ' + who + '.');
        } else {
            addLog(at, 'First reply by ' + who, 'Answered in ' + fmt(took) + ' after the new owner took over. The first miss is still on the record.', 'warn');
            setState('late', 'Answered late. The miss stays on the record.', 'Answered late by ' + who + '. The first miss stays on the record.');
        }
        finished();
    };

    el.pills.forEach((pill) => pill.addEventListener('click', () => {
        scene = SCENES[pill.dataset.roomScene] || SCENES.clinic;
        el.pills.forEach((p) => p.setAttribute('aria-checked', String(p === pill)));
        reset();
    }));
    el.run.addEventListener('click', run);
    el.reply.addEventListener('click', reply);
    el.reset.addEventListener('click', reset);

    root.classList.add('is-live');
    [el.run, el.reply, el.reset].forEach((b) => { b.hidden = false; });
    reset();
}
