import { Panel as SharedPanel } from '@/components/v11/Panel';
import { Discussion } from './Discussion';
import type { Props } from './types';
export function MessagesView({
    messages,
    project: p,
    url,
}: Pick<Props, 'messages' | 'project'> & { url: string }) {
    return (
        <SharedPanel className="db-box cp-details">
            <h2>Project messages</h2>
            {!messages.length && (
                <p>
                    Start a conversation with {p.owner || 'the project team'}{' '}
                    about {p.name}.
                </p>
            )}
            <Discussion
                key={url}
                label="New message"
                endpoint={url + '/messages'}
                items={messages}
                limit={10000}
            />
        </SharedPanel>
    );
}
