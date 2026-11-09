import '@fontsource-variable/geist';
// The CSP build: the page policy forbids unsafe-eval, so every expression below is a plain property or method.
import Alpine from '@alpinejs/csp';

const fmt = (zone, opts) => new Intl.DateTimeFormat('en', { timeZone: zone, ...opts });

/** Theme and direction switches (the sidebar footer). */
Alpine.data('shell', () => ({
    dark: document.documentElement.classList.contains('dark'),
    get themeLabel() { return this.dark ? 'Light mode' : 'Dark mode'; },
    toggleDark() {
        this.dark = !this.dark;
        document.documentElement.classList.toggle('dark', this.dark);
        try { localStorage.setItem('rw-theme', this.dark ? 'dark' : 'light'); } catch (e) {}
    },
    // The left menu can be hidden; the choice is remembered on this device.
    toggleNav() {
        const closed = document.documentElement.classList.toggle('nav-closed');
        try { localStorage.setItem('rw-nav', closed ? 'closed' : 'open'); } catch (e) {}
    },
    toggleRtl() { document.documentElement.dir = document.documentElement.dir === 'rtl' ? 'ltr' : 'rtl'; },
}));

/** The workspace's own time in the header. */
Alpine.data('workspaceClock', () => ({
    now: Date.now(),
    zone: undefined,
    init() {
        this.zone = this.$el.dataset.zone || undefined;
        setInterval(() => (this.now = Date.now()), 1000);
    },
    get text() { try { return fmt(this.zone, { hour: 'numeric', minute: '2-digit' }).format(this.now); } catch (e) { return fmt(undefined, { hour: 'numeric', minute: '2-digit' }).format(this.now); } },
}));

// "5h 28m" for an hour or more, "12m 30s" below an hour: units are spelled out so nobody has to guess what 5:28:58 means.
const clockText = (due, now, withSeconds = false) => {
    const s = Math.floor(Math.abs(due - now) / 1000);
    const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), sec = s % 60;
    if (h >= 24) return `${Math.floor(h / 24)}d ${h % 24}h`;
    if (h) return withSeconds ? `${h}h ${String(m).padStart(2, '0')}m ${String(sec).padStart(2, '0')}s` : `${h}h ${m}m`;
    return `${m}m ${String(sec).padStart(2, '0')}s`;
};

/** The Today screen: the selected lead and the side panel. Rows come from the server as JSON on the root element. */
Alpine.data('today', () => ({
    rows: [],
    sel: null,
    now: Date.now(),
    init() {
        this.rows = JSON.parse(this.$el.dataset.rows || '[]');
        this.sel = this.rows.length ? this.rows[0].id : null;
        setInterval(() => (this.now = Date.now()), 1000);
    },
    pick(event) { this.sel = event.currentTarget.dataset.id; },
    get cur() { return this.rows.find((r) => r.id === this.sel) || null; },
    get has() { return this.cur !== null; },
    get curLate() { return this.cur ? this.now > this.cur.due : false; },
    get curClock() { return this.cur ? clockText(this.cur.due, this.now, true) : ''; },
    get curClockLabel() { return this.curLate ? 'Reply is overdue by' : 'Time left to reply'; },
    get curBox() { return 'mx-6 mt-5 border-y border-line py-4'; },
    get curBoxLabel() { return 'text-[11.5px] font-medium uppercase tracking-wide ' + (this.curLate ? 'text-late' : 'text-ink-3'); },
    get curBoxClock() { return 'clock mt-1 text-[34px] font-medium leading-none ' + (this.curLate ? 'text-late' : 'text-ink'); },
    get curOwner() { return this.cur && this.cur.owner ? this.cur.owner : 'Not assigned'; },
    get curOwnerClass() { return this.cur && this.cur.owner ? '' : 'text-late'; },
    get curAction() { return this.cur ? this.cur.action + ' now' : ''; },
    get curSub() { return this.cur ? this.cur.company || this.cur.source : ''; },
    get curAvatar() { return 'av av-' + (this.cur ? this.cur.hue : 0) + ' grid size-12 place-items-center rounded-full text-[15px] font-semibold'; },
    get curHasEvents() { return !!(this.cur && this.cur.events && this.cur.events.length); },
    get curHasPhone() { return !!(this.cur && this.cur.phone); },
}));

/** The local demo account buttons on the sign-in page fill the form; the password is the seeded demo one. */
Alpine.data('loginFill', () => ({
    fill(event) {
        document.getElementById('email').value = event.currentTarget.dataset.fill;
        document.getElementById('password').value = 'password';
        document.getElementById('password').focus();
    },
}));

/** The filter row folds away behind a button on phones; on wide screens it is always shown. */
Alpine.data('filterBox', () => ({
    open: false,
    init() { this.open = this.$el.dataset.open === '1'; },
    toggle() { this.open = !this.open; },
    get boxClass() { return this.open ? 'flex' : 'hidden md:flex'; },
    get buttonLabel() { return this.open ? 'Hide filters' : 'Filters'; },
}));

/** A select that sends its form the moment it changes (move a deal, filter by owner). No inline script needed. */
Alpine.data('autoSubmit', () => ({
    submit(event) { event.target.form.submit(); },
}));

/** The big clock on the lead page: the deadline is a data attribute, the browser only counts. */
Alpine.data('focusClock', () => ({
    due: 0,
    now: Date.now(),
    init() {
        this.due = Number(this.$el.dataset.due);
        setInterval(() => (this.now = Date.now()), 1000);
    },
    get late() { return this.now > this.due; },
    get label() { return clockText(this.due, this.now, true); },
    get caption() { return this.late ? 'REPLY IS OVERDUE BY' : 'TIME LEFT TO REPLY'; },
    get captionClass() { return 'text-[11.5px] font-medium tracking-[.08em] ' + (this.late ? 'text-late' : 'text-ink-3'); },
    get clockClass() { return 'clock text-[40px] md:text-[44px] font-medium leading-none ' + (this.late ? 'text-late' : 'text-ink'); },
}));

/** One queue row. Deadline and zone are data attributes; the browser only counts. */
Alpine.data('leadRow', () => ({
    due: 0,
    zone: '',
    now: Date.now(),
    init() {
        this.due = Number(this.$el.dataset.due);
        this.zone = this.$el.dataset.zone || '';
        setInterval(() => (this.now = Date.now()), 1000);
    },
    get selected() { return this.$data.sel === this.$el.dataset.id; },
    get rowClass() { return this.selected ? 'bg-surface-2' : 'hover:bg-surface-2'; },
    get left() { return this.due - this.now; },
    get late() { return this.left < 0; },
    get state() { return this.left < 0 ? 'late' : this.left < 300000 ? 'soon' : 'ok'; },
    get clock() { return clockText(this.due, this.now); },
    get clockClass() { return 'clock text-[20px] font-semibold leading-6 ' + (this.state === 'late' ? 'text-late' : this.state === 'soon' ? 'text-warn' : 'text-ink'); },
    // Every clock says what it measures: time left to reply, or how long the reply is overdue.
    get clockCaption() { return this.state === 'late' ? 'overdue' : this.state === 'soon' ? 'left, due soon' : 'left to reply'; },
    get captionClass() { return 'text-[11px] font-medium ' + (this.state === 'late' ? 'text-late' : this.state === 'soon' ? 'text-warn' : 'text-ink-3'); },
    get railClass() { return 'absolute inset-y-0 start-0 w-[3px] ' + (this.state === 'late' ? 'bg-late' : this.state === 'soon' ? 'bg-warn' : 'bg-transparent'); },
    get hasZone() { return this.zone !== ''; },
    get localText() { try { return fmt(this.zone, { hour: 'numeric', minute: '2-digit' }).format(this.now); } catch (e) { return ''; } },
    get dotClass() {
        let h = 12;
        try { h = Number(fmt(this.zone, { hour: 'numeric', hourCycle: 'h23' }).format(this.now)); } catch (e) {}
        return 'size-1.5 rounded-full ' + (h >= 8 && h < 20 ? 'bg-ok' : h >= 7 && h < 22 ? 'bg-warn' : 'bg-ink-3');
    },
}));

window.Alpine = Alpine;
Alpine.start();
