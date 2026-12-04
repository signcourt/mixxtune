import { router, usePage } from '@inertiajs/react';
import axios from 'axios';
import { useCallback, useEffect, useState } from 'react';

/*
 * W247 MIXXTUNE_WORK_STATION
 * The pop-up of the Work Station: as soon as the desk before finishes, the next staff member's open
 * page shows "new work for you" in the centre (asked from the server once a minute).
 */
export default function WorkFreshPopup() {
    const uid = usePage().props?.auth?.user?.id ?? 'x';
    const key = `mt_work_seen_${uid}`;
    const [items, setItems] = useState([]);
    const [stamp, setStamp] = useState(0);

    const check = useCallback(() => {
        axios.get('/work/fresh', { headers: { Accept: 'application/json' } }).then(({ data }) => {
            let seen = 0;
            try {
                seen = Number(window.localStorage.getItem(key) || 0);
            } catch (e) {
                seen = 0;
            }
            /* first visit on this browser: only what arrived in the last day pops up */
            const from = seen || (data.now - 86400);
            const fresh = (data.items || []).filter((i) => i.fresh_at > from && i.fresh_at <= data.now);
            setStamp(data.now);
            setItems(fresh);
        }).catch(() => {});
    }, [key]);

    useEffect(() => {
        check();
        const t = window.setInterval(check, 60000);
        return () => window.clearInterval(t);
    }, [check]);

    const close = (open) => {
        try {
            window.localStorage.setItem(key, String(stamp));
        } catch (e) {
            /* private window: the pop-up simply shows again */
        }
        setItems([]);
        if (open) {
            router.visit('/work');
        } else {
            router.reload({ preserveScroll: true });
        }
    };

    if (items.length === 0) {
        return null;
    }

    return (
        <div className="fixed inset-0 z-[90] flex items-center justify-center bg-slate-900/50 p-4">
            <div className="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
                <div className="text-lg font-bold text-slate-900">🔔 New work for you ({items.length})</div>
                <div className="mt-3 max-h-72 space-y-2 overflow-y-auto">
                    {items.map((i) => (
                        <div key={i.id} className="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                            <div className="text-sm font-semibold text-slate-900">{i.title}</div>
                            <div className="text-xs text-slate-600">{i.song} · {i.channel}</div>
                        </div>
                    ))}
                </div>
                <div className="mt-5 flex justify-end gap-2">
                    <button onClick={() => close(false)} className="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">OK</button>
                    <button onClick={() => close(true)} className="rounded-lg bg-violet-600 px-4 py-2 text-sm font-semibold text-white hover:bg-violet-700">Open my work</button>
                </div>
            </div>
        </div>
    );
}
