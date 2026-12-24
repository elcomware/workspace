import { useT } from '@/lib/i18n';
import { Panel as SharedPanel } from '@/components/design-system/Panel';
import { Discussion } from './Discussion';
import type { Props } from './types';
export function MessagesView({
    messages,
    project: p,
    url,
}: Pick<Props, 'messages' | 'project'> & { url: string }) {
    const { t } = useT();
    return (
        <SharedPanel className="db-box cp-details">
            <h2>{t('Project messages')}</h2>
            {!messages.length && (
                <p>
                    {t('Start a conversation with :owner about :project.', {
                        owner: p.owner || t('Project team'),
                        project: p.name,
                    })}
                </p>
            )}
            <Discussion
                key={url}
                label={t('New message')}
                endpoint={url + '/messages'}
                items={messages}
                limit={10000}
            />
        </SharedPanel>
    );
}
