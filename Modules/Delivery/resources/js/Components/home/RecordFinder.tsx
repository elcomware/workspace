import { router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { Combobox } from '@/components/v11/Controls';
import type { Workspace } from './model';

export function RecordFinder({
    base,
    id,
    projects,
    performance,
    tasks,
    processNames,
    otherProjects = [],
}: Workspace) {
    const visible = projects
        .filter((p) => !id || p.id === id)
        .map((p) => ({
            id: p.id,
            code: p.code,
            tasks: tasks.filter((t) => t.projectId === p.id),
            ...performance[p.id],
        }));
    const options = [...visible, ...otherProjects].flatMap((p) => {
        const entry = (kind: string, title: string, path: string) => ({
            label: [p.code, kind, title].join(' · '),
            value: base + '?project=' + p.id + '&tab=' + path,
        });
        return [
            ...p.tasks.map((t) =>
                entry('Task', t.title, 'work&layout=list&task=' + t.id),
            ),
            ...(p.links ?? []).map((r) =>
                entry(
                    r.kind,
                    r.title,
                    'registers&kind=' +
                        encodeURIComponent(r.kind) +
                        '&record=' +
                        r.id,
                ),
            ),
            ...p.phases.flatMap((ph) => {
                const url = 'gates&phase=' + ph.id;
                return [
                    entry('Gate', ph.name, url),
                    ...(ph.items ?? []).map((title, i) =>
                        entry(
                            'Deliverable',
                            title,
                            url + '&deliverable=' + (i + 1),
                        ),
                    ),
                ];
            }),
            ...Object.entries(processNames ?? {}).map(([key, title]) =>
                entry('Process ' + key, title, 'matrix&process=' + key),
            ),
        ];
    });
    return (
        <span className="dx-finder">
            <Search size={15} aria-hidden />
            <Combobox
                label="Record"
                placeholder="Find record"
                value=""
                options={options}
                onChange={(url) => router.visit(url)}
            />
        </span>
    );
}
