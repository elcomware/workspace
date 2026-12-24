import { useFormat } from '@/lib/format';
import { Button } from '@/components/design-system/Button';
import { useState } from 'react';
import { InlineText, saveWithUndo } from '@/components/design-system/Controls';
import { MediaPicker } from '@/components/design-system/MediaPicker';
import { date } from '../delivery/desk-model';
import type { ViewProps, Row } from './model';
export function TaskActivity({ p, t }: { p: ViewProps; t: Row }) {
    const formatter = useFormat();
    const [picker, setPicker] = useState(false);
    const checklist = t.checklist ?? [];
    const replace = (next: typeof checklist) => {
        const send = (items: typeof checklist) =>
            p.send('/work/' + p.project.id, { task: t.id, checklist: items });
        void saveWithUndo(
            'Checklist',
            () => send(next),
            () => send(checklist),
        );
    };
    return (
        <>
            <section className="wk-stack">
                <h3>
                    Checklist · {checklist.filter((c) => c.done).length}/
                    {checklist.length}
                </h3>
                {checklist.map((item, i) => (
                    <div className="wk-tools" key={i}>
                        <input
                            type="checkbox"
                            aria-label={item.text}
                            disabled={!p.edit}
                            checked={item.done}
                            onChange={() =>
                                replace(
                                    checklist.map((x, j) =>
                                        i === j ? { ...x, done: !x.done } : x,
                                    ),
                                )
                            }
                        />
                        <InlineText
                            label="Item"
                            value={item.text}
                            required
                            disabled={!p.edit}
                            onChange={(text) =>
                                replace(
                                    checklist.map((x, j) =>
                                        i === j ? { ...x, text } : x,
                                    ),
                                )
                            }
                        />
                    </div>
                ))}
                {p.edit && (
                    <form
                        className="wk-tools"
                        onSubmit={(e) => {
                            e.preventDefault();
                            const f = e.currentTarget;
                            const text = new FormData(f).get('text');
                            if (typeof text === 'string' && text.trim()) {
                                replace([...checklist, { text, done: false }]);
                                f.reset();
                            }
                        }}
                    >
                        <input
                            aria-label="Checklist item"
                            name="text"
                            placeholder="New checklist item"
                            required
                        />
                        <Button type="submit">Add</Button>
                    </form>
                )}
            </section>
            <section className="wk-stack">
                <h3>
                    Time · {Math.floor(t.minutes / 60)}h {t.minutes % 60}m
                </h3>
                {p.edit && (
                    <form
                        className="wk-tools"
                        onSubmit={async (e) => {
                            e.preventDefault();
                            const f = e.currentTarget;
                            const data = new FormData(f);
                            const minutes =
                                60 * Number(data.get('hours')) +
                                Number(data.get('minutes'));
                            if (
                                await p.post('/tasks/' + t.id + '/time', {
                                    minutes,
                                    worked_on: p.today,
                                })
                            )
                                f.reset();
                        }}
                    >
                        <label className="wk-tools">
                            <input
                                aria-label="Hours"
                                name="hours"
                                type="number"
                                min={0}
                                max={24}
                                defaultValue={0}
                            />{' '}
                            h
                        </label>
                        <label className="wk-tools">
                            <input
                                aria-label="Minutes"
                                name="minutes"
                                type="number"
                                min={0}
                                max={59}
                                defaultValue={30}
                            />{' '}
                            min
                        </label>
                        <Button type="submit">Log today</Button>
                    </form>
                )}
            </section>
            <section className="wk-stack">
                <div className="wk-tools">
                    <h3>Files · {Object.keys(t.files ?? {}).length}</h3>
                    {p.edit && (
                        <Button onClick={() => setPicker(true)}>
                            Attach file
                        </Button>
                    )}
                </div>
                {Object.values(t.files ?? {}).map((f) => (
                    <a key={f.url} href={f.url}>
                        {f.title}
                    </a>
                ))}
                <MediaPicker
                    modern
                    open={picker}
                    onClose={() => setPicker(false)}
                    spaceKey={p.info.space}
                    onSelect={(items) => {
                        setPicker(false);
                        if (items.length)
                            void p.save({ task: t.id, file: items[0].id });
                    }}
                />
            </section>
            <section className="wk-stack">
                <h3>Activity</h3>
                {p.edit && (
                    <form
                        className="wk-stack"
                        onSubmit={async (e) => {
                            e.preventDefault();
                            const f = e.currentTarget;
                            if (
                                await p.save({
                                    task: t.id,
                                    comment: new FormData(f).get('comment'),
                                })
                            )
                                f.reset();
                        }}
                    >
                        <textarea
                            aria-label="Comment"
                            placeholder="Write a comment"
                            name="comment"
                            required
                        />
                        <Button type="submit">Comment</Button>
                    </form>
                )}
                {[...(t.history ?? [])].reverse().map((h, i) => (
                    <article key={i}>
                        <small>
                            {p.person(h.by)} · {date(formatter, h.at, true)}
                        </small>
                        <p>{h.message}</p>
                    </article>
                ))}
            </section>
        </>
    );
}
