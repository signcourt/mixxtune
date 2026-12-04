import axios from 'axios';
import { useCallback, useEffect, useRef, useState } from 'react';

/*
 * W251 MIXXTUNE_WORK_CLOCK
 * Runs on every page of an office staff member, from login to logout.
 * - With Chrome's "idle detection" permission it knows whether the keyboard / mouse of the whole
 *   computer is in use (never what is typed). Without it, only activity inside this page counts.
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
    const [perm, setPerm] = useState('checking'); /* checking | prompt | system | page | unsupported */
    const [asking, setAsking] = useState(false);
    const [left, setLeft] = useState(0);
    const [state, setState] = useState('active'); /* active | idle */
    const [tot, setTot] = useState(null); /* {active, idle, break, target, tracking} */
    const [idleSince, setIdleSince] = useState(null);

    const r = useRef({ lastActive: Date.now(), sysIdle: false, sysIdleAt: 0, locked: false, state: 'active', asking: false, askAt: 0, mode: 'page', ask: 120, within: 60, tracking: true, detector: null, abort: null });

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
        (async () => {
            if (!('IdleDetector' in window)) { setPerm('unsupported'); return; }
            try {
                const p = await navigator.permissions.query({ name: 'idle-detection' });
                if (dead) return;
                if (p.state === 'granted') startSystem();
                else if (p.state === 'prompt') setPerm('prompt');
                else setPerm('page');
            } catch (e) {
                setPerm('prompt');
            }
        })();
        return () => { dead = true; try { r.current.abort?.abort(); } catch (e) { /* ignore */ } };
    }, [startSystem]);

    const allow = async () => {
        try {
            const res = await window.IdleDetector.requestPermission();
            if (res === 'granted') { await startSystem(); return; }
        } catch (e) { /* fall through */ }
        r.current.mode = 'page';
        setPerm('page');
    };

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
        if (perm === 'checking' || perm === 'prompt') return undefined;
        send(r.current.state);
        const tick = window.setInterval(() => {
            const c = r.current;
            if (!c.tracking) return;
            const now = Date.now();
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
    }, [perm, send]);

    const tracking = tot?.tracking !== false;
    const onBreak = tot?.state === 'break';
    const dot = !tracking ? 'bg-slate-400' : onBreak ? 'bg-amber-400' : state === 'active' ? 'bg-emerald-500' : 'bg-rose-500';
    const label = !tracking ? 'Not clocked in' : onBreak ? 'On break' : state === 'active' ? 'Working' : 'Inactive';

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
                            Worked {hm(tot.active || 0)} of {hm(tot.target || 0)} · inactive {hm(tot.idle || 0)}
                        </div>
                    )}
                    {(perm === 'page' || perm === 'unsupported') && (
                        <div className="mt-0.5 max-w-[15rem] text-[11px] text-amber-700">Only activity on this page is counted. Use Google Chrome and allow the activity check.</div>
                    )}
                </div>
            )}

            {perm === 'prompt' && (
                <div className="fixed inset-0 z-[95] flex items-center justify-center bg-slate-900/60 p-4">
                    <div className="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
                        <div className="text-lg font-bold text-slate-900">Allow the activity check</div>
                        <p className="mt-2 text-sm text-slate-600">
                            Your office counts work time from login to logout. Chrome will ask to let Mixx Tune know when you are using this computer.
                            It only tells us whether the keyboard and mouse are in use — never what you type, and never your screen.
                        </p>
                        <p className="mt-2 text-sm text-slate-600">If there is no activity for 2 minutes you are asked &quot;Are you working?&quot;. No answer within 1 minute counts as inactive time.</p>
                        <div className="mt-5 flex justify-end gap-2">
                            <button onClick={() => { r.current.mode = 'page'; setPerm('page'); }} className="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-50">Not now</button>
                            <button onClick={allow} className="rounded-lg bg-violet-600 px-4 py-2 text-sm font-semibold text-white hover:bg-violet-700">Allow</button>
                        </div>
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
