import { router } from '@inertiajs/react';
import { uiConfirm, uiPrompt } from '@/ui/dialog';

/* W247 MIXXTUNE_WORK_STATION: the buttons of a step - Done, Pending + reason, Still claimed */
export async function stepDone(s) {
    let link = null;
    if (s.need_link) {
        link = await uiPrompt(`"${s.song}" — paste the YouTube link of the uploaded video:`, '');
        if (link === null || !link.trim()) return;
    } else if (!(await uiConfirm(`Mark "${s.title}" done for "${s.song}"?`, { okText: 'Yes, done' }))) {
        return;
    }
    router.post(`/work/steps/${s.id}/done`, { link }, { preserveScroll: true });
}

export async function stepPending(s) {
    const reason = await uiPrompt(`Why is "${s.title}" pending for "${s.song}"? (the manager sees this)`, s.reason || '');
    if (reason === null || !reason.trim()) return;
    router.post(`/work/steps/${s.id}/pending`, { reason }, { preserveScroll: true });
}

export async function stepStillClaimed(s) {
    const note = await uiPrompt(`"${s.song}" — on what is the claim still there? (a new "Release the claim" step is made)`, '');
    if (note === null || !note.trim()) return;
    router.post(`/work/steps/${s.id}/still-claimed`, { note }, { preserveScroll: true });
}
