import axios from 'axios';
import { router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';

/*
 * W251 MIXXTUNE_WORK_CLOCK
 * Runs on every page of an office staff member, from login to logout.
 * - Counting starts at once, with no box of ours. On the first click Chrome itself asks once
 *   ("know when you're actively using this device"); allowed, the keyboard / mouse of the whole
 *   computer counts (never what is typed). Until then only activity inside this page counts.
 * - W253: at the lunch time set by the Super Admin every screen shows "Lunch break"; it is break
 *   time for everybody, confirmed or not.
 * - No activity for a while -> a centre pop-up asks "Are you working?". No answer -> that time is inactive.
 * - Every 30 s the state is sent to the server, which keeps the day's stretches.
 */
const BEAT_MS = 30000;
const LEADER_KEY = 'mt_act_leader';
const LAST_KEY = 'mt_act_last';
const tabId = Math.random().toString(36).slice(2);

const ls = {
    get(k) { try { return window.localStorage.getItem(k); } catch (e) { return null; } },
    set(k, v) { try { window.localStorage.setItem(k, v); } catch (e) { /* private window */ } },
};
const hm = (s) => `${Math.floor(s / 3600)}h ${String(Math.floor((s % 3600) / 60)).padStart(2, '0')}m`;

function beep() {
    try {
        const Ctx = window.AudioContext || window.webkitAudioContext;
        const ctx = new Ctx();
        const o = ctx.createOscillator();
        const g = ctx.createGain();
        o.connect(g); g.connect(ctx.destination);
        o.frequency.value = 880; g.gain.value = 0.08;
        o.start(); o.stop(ctx.currentTime + 0.35);
        window.setTimeout(() => ctx.close(), 600);
    } catch (e) { /* no sound is fine */ }
}

export default function ActivityTracker() {
    const [perm, setPerm] = useState('page'); /* system | page | unsupported */
    const [lunch, setLunch] = useState(null); /* {start, end, from, to} seconds */
    const [lunchBox, setLunchBox] = useState(null); /* 'start' | 'end' | null */
    const [asking, setAsking] = useState(false);
    const [left, setLeft] = useState(0);
    const [state, setState] = useState('active'); /* active | idle */
    const [tot, setTot] = useState(null); /* {active, idle, break, target, tracking} */
    const [idleSince, setIdleSince] = useState(null);

    const r = useRef({ lastActive: Date.now(), sysIdle: false, sysIdleAt: 0, locked: false, state: 'active', asking: false, askAt: 0, mode: 'page', ask: 120, within: 60, tracking: true, detector: null, abort: null, lunch: null, skew: 0, inLunch: false, asked: false });

    const isLeader = () => {
        const raw = ls.get(LEADER_KEY);
        const [id, ts] = raw ? raw.split(':') : [];
        if (!id || id === tabId || Date.now() - Number(ts || 0) > 25000) {
            ls.set(LEADER_KEY, `${tabId}:${Date.now()}`);
            return true;
        }
        return false;
    };

    const send = useCallback((st, back = 0) => {
        if (!isLeader()) return;
        axios.post('/office/activity', { state: st, back, mode: r.current.mode }, { headers: { Accept: 'application/json' } }).then(({ data }) => {
            r.current.tracking = data.tracking !== false;
            if (data.ask_after) { r.current.ask = data.ask_after; r.current.within = data.answer_within; }
            if (data.now) r.current.skew = data.now * 1000 - Date.now();
            r.current.lunch = data.lunch || null;
            setLunch(data.lunch || null);
            setTot(data);
            /* real activity on the computer keeps the login alive (the idle sign-out watches this page only) */
            if (st === 'active' && r.current.mode === 'system') {
                try { window.dispatchEvent(new Event('keydown')); } catch (e) { /* ignore */ }
            }
        }).catch(() => {});
    }, []);

    const goActive = useCallback(() => {
        const c = r.current;
        c.lastActive = Date.now();
        if (c.asking) { c.asking = false; setAsking(false); }
        if (c.state !== 'active') {
            c.state = 'active'; setState('active'); setIdleSince(null);
            send('active');
        }
    }, [send]);

    /* start: whole-computer detection when Chrome allows it */
    const startSystem = useCallback(async () => {
        try {
            const abort = new AbortController();
            const det = new window.IdleDetector();
            det.addEventListener('change', () => {
                const c = r.current;
                c.locked = det.screenState === 'locked';
                if (det.userState === 'active' && !c.locked) {
                    c.sysIdle = false;
                    goActive();
                } else if (!c.sysIdle) {
                    c.sysIdle = true;
                    c.sysIdleAt = Date.now() - (c.locked ? 0 : 60000);
                }
            });
            await det.start({ threshold: 60000, signal: abort.signal });
            r.current.detector = det; r.current.abort = abort; r.current.mode = 'system';
            setPerm('system');
        } catch (e) {
            r.current.mode = 'page';
            setPerm('page');
        }
    }, [goActive]);

    useEffect(() => {
        let dead = false;
        /* no box of ours: the first click or key on the page lets Chrome ask its own one-time question */
        const firstTouch = async () => {
            if (r.current.asked) return;
            r.current.asked = true;
            window.removeEventListener('pointerdown', firstTouch, true);
            window.removeEventListener('keydown', firstTouch, true);
            try {
                const res = await window.IdleDetector.requestPermission();
                if (res === 'granted' && !dead) startSystem();
            } catch (e) { /* stays on page mode */ }
        };
        (async () => {
            if (!('IdleDetector' in window)) { setPerm('unsupported'); return; }
            let st = 'prompt';
            try {
                st = (await navigator.permissions.query({ name: 'idle-detection' })).state;
            } catch (e) { st = 'prompt'; }
            if (dead) return;
            if (st === 'granted') startSystem();
            else if (st === 'prompt') {
                window.addEventListener('pointerdown', firstTouch, true);
                window.addEventListener('keydown', firstTouch, true);
            }
        })();
        return () => {
            dead = true;
            window.removeEventListener('pointerdown', firstTouch, true);
            window.removeEventListener('keydown', firstTouch, true);
            try { r.current.abort?.abort(); } catch (e) { /* ignore */ }
        };
    }, [startSystem]);

    /* activity inside this page (always listened to; the only signal in "page" mode) */
    useEffect(() => {
        let lastWrite = 0;
        const on = () => {
            const now = Date.now();
            if (now - lastWrite > 2000) { lastWrite = now; ls.set(LAST_KEY, String(now)); }
            if (r.current.mode === 'page' || r.current.asking || r.current.state === 'idle') goActive();
            else r.current.lastActive = now;
        };
        const evs = ['mousemove', 'mousedown', 'keydown', 'wheel', 'touchstart', 'scroll'];
        evs.forEach((e) => window.addEventListener(e, on, { passive: true }));
        return () => evs.forEach((e) => window.removeEventListener(e, on));
    }, [goActive]);

    /* the clock: decides idle, asks, and beats */
    useEffect(() => {
        send(r.current.state);
        const tick = window.setInterval(() => {
            const c = r.current;
            if (!c.tracking) return;
            const now = Date.now();
            /* W253: lunch - break time for everybody; nothing is asked and nobody is marked inactive in it */
            const srv = (now + c.skew) / 1000;
            const inLunch = Boolean(c.lunch && srv >= c.lunch.start && srv < c.lunch.end);
            if (inLunch !== c.inLunch) {
                c.inLunch = inLunch;
                setLunchBox(inLunch ? 'start' : 'end');
                beep();
                if (inLunch) {
                    c.asking = false; setAsking(false);
                    if (c.state !== 'active') { c.state = 'active'; setState('active'); setIdleSince(null); }
                } else {
                    c.lastActive = now; c.sysIdleAt = now;
                }
                send('active');
            }
            if (inLunch) return;
            if (c.mode === 'page') {
                const other = Number(ls.get(LAST_KEY) || 0);
                if (other > c.lastActive) c.lastActive = other;
            }
            const idleFor = c.mode === 'system' ? (c.sysIdle ? now - c.sysIdleAt : 0) : now - c.lastActive;
            if (c.state === 'active') {
                if (c.mode === 'system' && c.locked) {
                    c.state = 'idle'; setState('idle'); setIdleSince(now); send('idle', 0);
                } else if (!c.asking && idleFor >= c.ask * 1000) {
                    c.asking = true; c.askAt = now; setAsking(true); setLeft(c.within); beep();
                } else if (c.asking) {
                    const remain = c.within - Math.floor((now - c.askAt) / 1000);
                    setLeft(Math.max(0, remain));
                    if (remain <= 0) {
                        c.asking = false; setAsking(false);
                        c.state = 'idle'; setState('idle'); setIdleSince(now - idleFor);
                        send('idle', Math.floor(idleFor / 1000));
                    }
                }
            }
        }, 1000);
        const beat = window.setInterval(() => send(r.current.state), BEAT_MS);
        return () => { window.clearInterval(tick); window.clearInterval(beat); };
    }, [send]);

    const tracking = tot?.tracking !== false;
    const onBreak = tot?.state === 'break' || r.current.inLunch;
    const dot = !tracking ? 'bg-slate-400' : onBreak ? 'bg-amber-400' : state === 'active' ? 'bg-emerald-500' : 'bg-rose-500';
    const label = !tracking ? 'Not clocked in' : r.current.inLunch ? `Lunch break till ${lunch?.to || ''}` : onBreak ? 'On break' : state === 'active' ? 'Working' : 'Inactive';

    return (
        <>
            {/* the little clock, always on screen */}
            {tot && (
                <div className="fixed bottom-3 right-3 z-[60] rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs shadow-lg">
                    <div className="flex items-center gap-2 font-semibold text-slate-800">
                        <span className={`inline-block h-2.5 w-2.5 rounded-full ${dot}`} /> {label}
                    </div>
                    {tracking && (
                        <div className="mt-0.5 text-slate-500">
                            Worked {hm(tot.active || 0)}{tot.target ? ` of ${hm(tot.target)}` : ''} · inactive {hm(tot.idle || 0)} · break {hm(tot.break || 0)}
                        </div>
                    )}
                    {/* W253: the break button, on every page */}
                    {tracking && !r.current.inLunch && (
                        <button
                            onClick={() => router.post(tot.state === 'break' ? '/office/break/end' : '/office/break/start', {}, { preserveScroll: true, onFinish: () => send('active') })}
                            className={`mt-1.5 w-full rounded-lg px-2 py-1 text-[11px] font-bold ${tot.state === 'break' ? 'bg-amber-500 text-white hover:bg-amber-600' : 'border border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-100'}`}
                        >
                            {tot.state === 'break' ? 'End break — back to work' : 'Take a break'}
                        </button>
                    )}
                    {(perm === 'page' || perm === 'unsupported') && (
                        <div className="mt-0.5 max-w-[15rem] text-[11px] text-amber-700">{perm === 'unsupported' ? 'Only activity on this page is counted. Use Google Chrome on a computer.' : 'Only activity on this page is counted until Chrome\u2019s question is answered with Allow.'}</div>
                    )}
                </div>
            )}

            {lunchBox && tracking && lunch && (
                <div className="fixed inset-0 z-[97] flex items-center justify-center bg-slate-900/70 p-4">
                    <div className="w-full max-w-sm rounded-2xl bg-white p-7 text-center shadow-2xl">
                        <div className="text-4xl">{lunchBox === 'start' ? '🍽️' : '⏰'}</div>
                        <div className="mt-2 text-xl font-bold text-slate-900">{lunchBox === 'start' ? 'Lunch break' : 'Lunch break is over'}</div>
                        <p className="mt-2 text-sm text-slate-600">
                            {lunchBox === 'start' ? `${lunch.from} – ${lunch.to}. This time is break time for everybody.` : 'Back to work — your work time is counting again.'}
                        </p>
                        <button onClick={() => { setLunchBox(null); if (lunchBox === 'end') goActive(); }} className="mt-5 rounded-lg bg-violet-600 px-6 py-2.5 text-sm font-bold text-white hover:bg-violet-700">{lunchBox === 'start' ? 'OK, on lunch' : 'OK, I am back'}</button>
                    </div>
                </div>
            )}

            {asking && tracking && (
                <div className="fixed inset-0 z-[96] flex items-center justify-center bg-slate-900/60 p-4">
                    <div className="w-full max-w-sm rounded-2xl bg-white p-6 text-center shadow-2xl">
                        <div className="text-lg font-bold text-slate-900">Are you working?</div>
                        <p className="mt-2 text-sm text-slate-600">No keyboard or mouse activity for a while. Answer in <span className="font-bold text-rose-600">{left}s</span> or this time is counted as inactive.</p>
                        <button onClick={goActive} className="mt-5 rounded-lg bg-emerald-600 px-6 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">Yes, I am working</button>
                    </div>
                </div>
            )}

            {state === 'idle' && tracking && !onBreak && (
                <div className="fixed inset-0 z-[94] flex items-center justify-center bg-slate-900/60 p-4">
                    <div className="w-full max-w-sm rounded-2xl bg-white p-6 text-center shadow-2xl">
                        <div className="text-lg font-bold text-rose-700">You are marked inactive</div>
                        <p className="mt-2 text-sm text-slate-600">
                            {idleSince ? `Inactive since ${new Date(idleSince).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}. ` : ''}
                            This time is not counted as work. Going out? Use the Break button instead.
                        </p>
                        <button onClick={goActive} className="mt-5 rounded-lg bg-emerald-600 px-6 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">I am back</button>
                    </div>
                </div>
            )}
        </>
    );
}
