import { Panel } from './Panel';
import { RichText } from './RichEditor';
import { useFormat } from '@/lib/format';
import { PersonChip } from './PersonChip';
export type NewsRef = {
    type: 'phase' | 'record' | 'file' | 'post';
    id: number;
};
export type News = {
    ref?: NewsRef;
    title: string;
    kind: string;
    summary: string | null;
    body?: string;
    at: string;
    by?: string;
    state: string;
    files?: string[];
};
export function ProjectNews({
    items,
    files,
}: {
    items: News[];
    files: { id: string; title: string; url: string }[];
}) {
    const formatter = useFormat();
    return (
        <div className="news-feed">
            {items.map((n, i) => (
                <Panel key={i} className="news-entry">
                    <div className="v-line">
                        <PersonChip
                            person={{ name: n.by || 'Project team' }}
                            full
                            size={23}
                        />
                        <small>
                            {formatter.date(n.at.slice(0, 10))} · {n.kind}
                        </small>
                        <span className="news-state">{n.state}</span>
                    </div>
                    <h3>{n.title.replace(/ · v(\d+)/g, ' · Version $1')}</h3>
                    {n.summary && <p>{n.summary}</p>}
                    {n.body && <RichText value={n.body} />}
                    {files
                        .filter((f) => n.files?.includes(f.id))
                        .map((f) => (
                            <a key={f.id} href={f.url}>
                                {f.title}
                            </a>
                        ))}
                </Panel>
            ))}
            {!items.length && <p>Shared updates will appear here.</p>}
        </div>
    );
}
