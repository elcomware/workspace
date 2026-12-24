import type { News, NewsRef } from '@/components/design-system/ProjectNews';
import type { Gate, Updates } from '../ProjectUpdates';
import type { Props, SharedFile } from '../project/types';
export const refKey = (ref: NewsRef) => ref.type + '-' + ref.id;
type BaseAction = {
    key: string;
    title: string;
    kind: string;
    due?: string;
    ref: NewsRef;
};
export type ActionItem = BaseAction &
    (
        | { type: 'phase'; gate: Gate }
        | { type: 'record'; record: Updates['records'][number] }
        | { type: 'file'; file: SharedFile }
    );
export function actionItems({
    updates,
    files,
    access,
}: Pick<Props, 'updates' | 'files' | 'access'>): ActionItem[] {
    const phases: ActionItem[] = access.canApprove
        ? updates.phases.flatMap(([gate]) =>
              gate?.approval && !gate.response
                  ? [
                        {
                            type: 'phase' as const,
                            key: 'phase-' + gate.id,
                            ref: { type: 'phase' as const, id: gate.id },
                            title: gate.name,
                            kind: 'Phase agreement',
                            due: gate.ends,
                            gate,
                        },
                    ]
                  : [],
          )
        : [];
    const changes: ActionItem[] = access.canApprove
        ? updates.records
              .filter(
                  (r) => r.kind === 'Change' && r.status === 'Awaiting client',
              )
              .map((record) => ({
                  type: 'record',
                  key: 'record-' + record.id,
                  ref: { type: 'record', id: record.id },
                  title: record.title,
                  kind: 'Change to approve',
                  record,
              }))
        : [];
    const pending: ActionItem[] = files
        .filter((file) => file.status === 'Pending')
        .map((file) => ({
            type: 'file',
            key: 'file-' + file.id,
            ref: { type: 'file', id: Number(file.id) },
            title: file.title,
            kind: 'File to review',
            file,
        }));
    return [...phases, ...pending, ...changes];
}
export function openPoints(updates: Updates) {
    return updates.records.filter(
        (r) =>
            ['Risk', 'Issue', 'Decision'].includes(r.kind) &&
            ![
                'Closed',
                'Resolved',
                'Done',
                'Verified',
                'Approved',
                'Accepted',
                'Complete',
                'Rejected',
                'Cancelled',
                'Archived',
            ].includes(r.status),
    );
}
export type FeedItem = News & { ref: NewsRef };
export function newsItems(news: FeedItem[], points: Updates['records']) {
    const pointRefs = new Set(points.map((p) => 'record-' + p.id));
    const seen = new Set<string>();
    return [...news]
        .sort((a, b) => Date.parse(b.at) - Date.parse(a.at))
        .filter((item) => {
            const key = refKey(item.ref);
            if (pointRefs.has(key) || seen.has(key)) return false;
            seen.add(key);
            return true;
        });
}
