import { Button } from '@/components/v11/Button';
import { Panel as SharedPanel } from '@/components/v11/Panel';
import { toast } from 'sonner';
import type { Selected } from './model';
export function Templates({ p, locked }: { p: Selected; locked: boolean }) {
    return (
        <SharedPanel className="dx-card">
            <div className="dx-row">
                <h2>Templates</h2>
                <small>{p.templates.length} available</small>
            </div>
            <div className="dx-row">
                {p.templates.map((t) => (
                    <Button
                        key={t.id}
                        disabled={locked}
                        onClick={async () => {
                            const r = await p.send(
                                '/projects/' + p.project.id + '/records',
                                { apply: t.id },
                            );
                            if (r === true) toast.success('Template applied');
                            else toast.error(String(r));
                        }}
                    >
                        Apply {t.name}
                    </Button>
                ))}
                {!p.templates.length && (
                    <small>
                        Save the current matrix to reuse its process selection
                        on another project.
                    </small>
                )}
            </div>
        </SharedPanel>
    );
}
