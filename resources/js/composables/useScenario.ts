import { useEcho, useEchoPresence } from '@laravel/echo-vue';
import { computed, onMounted, reactive, ref } from 'vue';
import { toast } from 'vue-sonner';
import { t } from '@/i18n';
import { postJson } from '@/lib/http';
import { tallyForMembers } from '@/lib/tally';
import type { MajorityRule, OurPosition, Tally } from '@/lib/tally';
import type { AssessmentPatch, AssessmentState, Member } from '@/types';

type ApplyResult = { batch_id: string; changed: AssessmentState[] };
type UndoResult = ApplyResult & { skipped: number[]; message: string };
type Viewer = { id: string; name: string };

/**
 * State of one scenario on the vote page: assessments, the live count, own
 * undo history, changes from others (Reverb) and who else is looking.
 * The server stays the source of truth: failed writes are rolled back.
 */
export function useScenario(options: {
    scenarioId: string;
    members: Member[];
    assessments: AssessmentState[];
    size: number;
    rule: MajorityRule;
    ourPosition: OurPosition;
    /** A Kommission: the chair votes and breaks a tie (D-106). */
    chairVotes?: boolean;
    updateUrl: string;
    undoUrl: string;
    /** Guests get changes on a channel of their own (D-074). */
    guestId?: string | null;
}) {
    const assessments = reactive(new Map<number, AssessmentState>());
    for (const a of options.assessments) assessments.set(a.person_id, a);

    const pending = ref(0);
    const history = ref<{ batchId: string; count: number }[]>([]);
    const viewers = ref<Viewer[]>([]);
    const lastRemoteChange = ref<{ by: string | null; count: number } | null>(
        null,
    );

    const stanceOf = (personId: number) =>
        assessments.get(personId)?.stance ?? 'unknown';

    const tally = computed<Tally>(() =>
        tallyForMembers(
            options.members.map((m) => ({
                stance: stanceOf(m.id),
                isPresident: m.isPresident,
            })),
            options.size,
            options.rule,
            options.ourPosition,
            options.chairVotes ?? false,
        ),
    );

    /** Replaces the whole state, e.g. when the server sends fresh props. */
    function reset(rows: AssessmentState[]) {
        assessments.clear();
        merge(rows);
    }

    function merge(rows: AssessmentState[]) {
        for (const row of rows) assessments.set(row.person_id, row);
    }

    async function apply(
        patches: AssessmentPatch[],
        label?: string,
    ): Promise<boolean> {
        if (patches.length === 0) return true;

        // Optimistic: show the change at once, roll back on error.
        const before = patches.map((p) => ({
            ...(assessments.get(p.person_id) as AssessmentState),
        }));
        for (const patch of patches) {
            const current = assessments.get(patch.person_id);
            if (current)
                assessments.set(patch.person_id, { ...current, ...patch });
        }

        pending.value++;
        try {
            const result = await postJson<ApplyResult>(options.updateUrl, {
                changes: patches,
            });
            merge(result.changed);

            if (result.changed.length > 0) {
                history.value.push({
                    batchId: result.batch_id,
                    count: result.changed.length,
                });

                if (result.changed.length > 1 || label) {
                    toast.success(
                        label ??
                            t(
                                'tally.changed',
                                { count: result.changed.length },
                                result.changed.length,
                            ),
                        {
                            action: {
                                label: t('tally.undo'),
                                onClick: () => undo(result.batch_id),
                            },
                        },
                    );
                }
            }

            return true;
        } catch (error) {
            merge(before);
            toast.error((error as Error).message || t('tally.saveFailed'));

            return false;
        } finally {
            pending.value--;
        }
    }

    async function undo(batchId?: string) {
        const entry = batchId
            ? history.value.find((h) => h.batchId === batchId)
            : history.value.at(-1);
        if (!entry) return;

        try {
            const result = await postJson<UndoResult>(options.undoUrl, {
                batch_id: entry.batchId,
            });
            merge(result.changed);
            history.value = history.value.filter(
                (h) => h.batchId !== entry.batchId,
            );
            toast.success(result.message);
        } catch (error) {
            toast.error((error as Error).message);
        }
    }

    // Changes by others (the sender doesn't get its own broadcast back).
    useEcho<{
        scenarioId: string;
        assessments: AssessmentState[];
        actorName: string | null;
    }>(
        options.guestId
            ? `guest.${options.guestId}`
            : `scenario.${options.scenarioId}`,
        '.assessments.changed',
        (event) => {
            // A guest's channel carries all votes of the affair.
            if (event.scenarioId !== options.scenarioId) return;
            merge(event.assessments);
            lastRemoteChange.value = {
                by: event.actorName,
                count: event.assessments.length,
            };
        },
    );

    // Who else is looking at this scenario.
    const presence = useEchoPresence(`scenario-presence.${options.scenarioId}`);
    onMounted(() => {
        presence
            .channel()
            .here((users: Viewer[]) => (viewers.value = users))
            .joining(
                (user: Viewer) =>
                    (viewers.value = [
                        ...viewers.value.filter((v) => v.id !== user.id),
                        user,
                    ]),
            )
            .leaving(
                (user: Viewer) =>
                    (viewers.value = viewers.value.filter(
                        (v) => v.id !== user.id,
                    )),
            );
    });

    return {
        assessments,
        stanceOf,
        tally,
        apply,
        undo,
        reset,
        history,
        pending,
        viewers,
        lastRemoteChange,
    };
}
