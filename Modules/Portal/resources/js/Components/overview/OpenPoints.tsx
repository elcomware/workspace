import { useT } from '@/lib/i18n';
import { useState } from 'react';
import { Panel } from '@/components/design-system/Panel';
import { Button } from '@/components/design-system/Button';
import { StatusChip } from '@/components/design-system/Controls';
import { CircleAlert } from 'lucide-react';
import type { Updates } from '../ProjectUpdates';
export function OpenPoints({ items }: { items: Updates['records'] }) {
    const { t } = useT();
    const [all, showAll] = useState(false);
    return (
        <Panel
            title={
                <span className="co-panel-title">
                    <span className="v-icon-tile">
                        <CircleAlert size={18} />
                    </span>
                    {t('Open points')}
                </span>
            }
            actions={
                items.length > 4 && (
                    <Button
                        variant="ghost"
                        size="sm"
                        aria-expanded={all}
                        onClick={() => showAll(!all)}
                    >
                        {t(all ? 'Show fewer' : 'See all')}
                    </Button>
                )
            }
        >
            {items.length ? (
                <ul className="co-points">
                    {(all ? items : items.slice(0, 4)).map((item) => (
                        <li key={item.id}>
                            <div className="co-point-heading">
                                <StatusChip value={t(item.kind)} />
                                <strong>{item.title}</strong>
                            </div>
                            {item.summary && (
                                <p className="co-snippet" title={item.summary}>
                                    {item.summary}
                                </p>
                            )}
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="co-quiet">
                    {t('No open risks, issues or decisions.')}
                </p>
            )}
        </Panel>
    );
}
