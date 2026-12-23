import { usePage } from '@inertiajs/vue3';
import * as guestRoutes from '@/routes/guest';
import * as guestAssessments from '@/routes/guest/assessments';
import * as guestComments from '@/routes/guest/comments';
import * as guestDocuments from '@/routes/guest/documents';
import * as guestResults from '@/routes/guest/results';
import * as guestScenarios from '@/routes/guest/scenarios';
import * as guestVotes from '@/routes/guest/votes';
import {
    interests as affairInterests,
    show as showAffair,
} from '@/routes/workspaces/affairs';
import { store as storeComment } from '@/routes/workspaces/affairs/comments';
import {
    markdown as documentMarkdown,
    pdf as documentPdf,
    show as showDocument,
} from '@/routes/workspaces/affairs/documents';
import { show as showResult } from '@/routes/workspaces/affairs/results';
import { show as showVote } from '@/routes/workspaces/affairs/votes';
import * as scenarios from '@/routes/workspaces/affairs/votes/scenarios';
import {
    undo,
    update,
} from '@/routes/workspaces/affairs/votes/scenarios/assessments';
import {
    destroy as destroyComment,
    update as updateComment,
} from '@/routes/workspaces/comments';

type AffairParams = { workspace: string; affair: string };
type VoteParams = AffairParams & { vote: string };
type ScenarioParams = VoteParams & { scenario: string };

/**
 * URLs inside one affair. Members and invite-link guests share the pages and
 * components, but guests have routes of their own (/guest/{affair}, D-071).
 */
export function useAffairRoutes() {
    const page = usePage();
    const guest = page.props?.guest ?? null;

    return {
        isGuest: guest !== null,
        affair: (p: AffairParams) =>
            guest ? guestRoutes.affair(p.affair).url : showAffair(p).url,
        vote: (p: VoteParams) =>
            guest
                ? guestVotes.show({ affair: p.affair, vote: p.vote }).url
                : showVote(p).url,
        result: (p: AffairParams & { result: string }) =>
            guest
                ? guestResults.show({ affair: p.affair, result: p.result }).url
                : showResult(p).url,
        document: (p: AffairParams & { document: string }) =>
            guest
                ? guestDocuments.show({
                      affair: p.affair,
                      document: p.document,
                  }).url
                : showDocument(p).url,
        /** A text document as Markdown (D-098). */
        documentMarkdown: (p: AffairParams & { document: string }) =>
            guest
                ? guestDocuments.markdown({
                      affair: p.affair,
                      document: p.document,
                  }).url
                : documentMarkdown(p).url,
        /** A text document as PDF (D-108). */
        documentPdf: (p: AffairParams & { document: string }) =>
            guest
                ? guestDocuments.pdf({
                      affair: p.affair,
                      document: p.document,
                  }).url
                : documentPdf(p).url,
        /** Interessenbindungen for the member dialog (D-100). */
        interests: (p: AffairParams) =>
            guest
                ? guestRoutes.interests(p.affair).url
                : affairInterests(p).url,
        storeComment: (p: AffairParams) =>
            guest ? guestComments.store(p.affair).url : storeComment(p).url,
        updateComment: (p: { workspace: string; comment: string }) =>
            guest
                ? guestComments.update({
                      affair: guest.affairId,
                      comment: p.comment,
                  }).url
                : updateComment(p).url,
        destroyComment: (p: { workspace: string; comment: string }) =>
            guest
                ? guestComments.destroy({
                      affair: guest.affairId,
                      comment: p.comment,
                  }).url
                : destroyComment(p).url,
        assess: (p: ScenarioParams) =>
            guest
                ? guestAssessments.update(withoutWorkspace(p)).url
                : update(p).url,
        undo: (p: ScenarioParams) =>
            guest
                ? guestAssessments.undo(withoutWorkspace(p)).url
                : undo(p).url,
        history: (p: ScenarioParams) =>
            guest
                ? guestRoutes.history(withoutWorkspace(p)).url
                : scenarios.history(p).url,
        scenario: (p: ScenarioParams) =>
            guest
                ? guestScenarios.show(withoutWorkspace(p)).url
                : scenarios.show(p).url,
        /** compare: scenarios to compare below the list */
        scenarioList: (p: VoteParams, compare: string[] = []) => {
            const options = compare.length ? { query: { compare } } : undefined;
            return guest
                ? guestScenarios.index(
                      { affair: p.affair, vote: p.vote },
                      options,
                  ).url
                : scenarios.index(p, options).url;
        },
        /** from: the scenario to preselect as a starting point */
        createScenario: (p: VoteParams, from?: string) => {
            const options = from ? { query: { from } } : undefined;
            return guest
                ? guestScenarios.create(
                      { affair: p.affair, vote: p.vote },
                      options,
                  ).url
                : scenarios.create(p, options).url;
        },
        /** q: what people search for */
        scenarioSources: (p: VoteParams, q: string) =>
            guest
                ? guestScenarios.sources(
                      { affair: p.affair, vote: p.vote },
                      { query: { q } },
                  ).url
                : scenarios.sources(p, { query: { q } }).url,
        storeScenario: (p: VoteParams) =>
            guest
                ? guestScenarios.store({ affair: p.affair, vote: p.vote }).url
                : scenarios.store(p).url,
        updateScenario: (p: ScenarioParams) =>
            guest
                ? guestScenarios.update(withoutWorkspace(p)).url
                : scenarios.update(p).url,
        destroyScenario: (p: ScenarioParams) =>
            guest
                ? guestScenarios.destroy(withoutWorkspace(p)).url
                : scenarios.destroy(p).url,
    };
}

const withoutWorkspace = ({ affair, vote, scenario }: ScenarioParams) => ({
    affair,
    vote,
    scenario,
});
