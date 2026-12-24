import { useFormat } from '@/lib/format';
import { Button } from '@/components/design-system/Button';
import { Panel as SharedPanel } from '@/components/design-system/Panel';
import { useState } from 'react';
import { date, safeLink } from '../delivery/desk-model';
import type { Selected } from './model';
import type { Version } from '../delivery/types';

export type SharingProps = Selected;
export function VersionReview({ p, v }: { p: SharingProps; v: Version }) {
    const formatter = useFormat();
    const [error, setError] = useState('');
    const [busy, pending] = useState(false);
    const link = safeLink(v.url);
    const submit = async (action: string, form?: HTMLFormElement) => {
        pending(true);
        const result = await p.send(
            '/desk/versions/' + v.id + '/' + action,
            form ? { body: new FormData(form).get('body') } : {},
        );
        if (result === true) form?.reset();
        setError(result === true ? '' : String(result));
        pending(false);
    };
    return (
        <SharedPanel className="dx-card">
            <div className="dx-row">
                <h3>{v.title}</h3>
                <span>{v.shared ? v.status : 'Internal'}</span>
            </div>
            <small>{date(formatter, v.created, true)}</small>
            <p>{v.description}</p>
            <div className="dx-row">
                {link && (
                    <a
                        className="v-button v-secondary"
                        target="_blank"
                        rel="noopener noreferrer"
                        href={link}
                    >
                        Open version
                    </a>
                )}
                {p.canManage && (
                    <Button
                        disabled={busy}
                        onClick={() => void submit('share')}
                    >
                        {v.shared ? 'Make internal' : 'Share version'}
                    </Button>
                )}
            </div>
            {v.comments.map((c) => (
                <div key={c.id}>
                    <small>
                        {c.author} · {date(formatter, c.at, true)}
                    </small>
                    <p>{c.body}</p>
                </div>
            ))}
            {v.shared && p.project.clientAccess && p.canManage && (
                <form
                    className="dx-row"
                    onSubmit={(e) => {
                        e.preventDefault();
                        void submit('comments', e.currentTarget);
                    }}
                >
                    <input
                        aria-label={'Feedback on ' + v.title}
                        name="body"
                        placeholder="Comment for the client"
                        required
                        maxLength={1800}
                    />
                    <Button type="submit" disabled={busy}>
                        Post comment
                    </Button>
                </form>
            )}
            {error && <p role="alert">{error}</p>}
        </SharedPanel>
    );
}
