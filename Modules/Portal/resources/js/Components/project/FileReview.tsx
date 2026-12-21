import { useFormat } from '@/lib/format';
import { Panel as SharedPanel } from '@/components/v11/Panel';
import { Button } from '@/components/v11/Button';
import { useForm } from '@inertiajs/react';
import { Check, ExternalLink } from 'lucide-react';
import { date } from '../ClientShell';
import { Discussion } from './Discussion';
import { fileLink } from './file-link';
import type { SharedFile } from './types';
export function FileReview({
    file,
    canApprove,
    url,
}: {
    file: SharedFile;
    canApprove: boolean;
    url: string;
}) {
    const formatter = useFormat();
    const path = url + '/versions/' + file.id;
    const form = useForm({ decision: '', comment: '' });
    const approve = form.data.decision === 'approved';
    const href = fileLink(file.url);
    return (
        <SharedPanel className="db-box cp-details">
            <div className="cp-split">
                <span className="cp-eyebrow">
                    Shared {date(formatter, file.created)}
                </span>
                <span
                    className="cp-status"
                    data-tone={
                        file.status === 'Approved'
                            ? 'ok'
                            : file.status === 'Pending'
                              ? undefined
                              : 'change'
                    }
                >
                    {file.status}
                </span>
            </div>
            <h2>{file.title}</h2>
            {file.description && <p>{file.description}</p>}
            {href ? (
                <a
                    className="v-button v-secondary"
                    href={href}
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    Open file <ExternalLink />
                </a>
            ) : (
                <small>No link supplied. Ask the team for a copy below.</small>
            )}
            {canApprove && file.status !== 'Approved' ? (
                form.data.decision ? (
                    <form
                        className="cp-stack client-foot"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(path + '/decide', {
                                preserveScroll: true,
                                onSuccess: () => form.reset(),
                            });
                        }}
                    >
                        <label>
                            {approve
                                ? 'Approval note (optional)'
                                : 'What needs to change?'}
                            <textarea
                                name="comment"
                                rows={3}
                                required={!approve}
                                maxLength={5000}
                                value={form.data.comment}
                                onChange={(e) =>
                                    form.setData('comment', e.target.value)
                                }
                            />
                        </label>
                        {Object.values(form.errors).map((error) => (
                            <p key={error} role="alert">
                                {error}
                            </p>
                        ))}
                        <div className="cp-actions">
                            <Button
                                disabled={form.processing}
                                variant="primary"
                                type="submit"
                            >
                                {approve
                                    ? 'Confirm approval'
                                    : 'Send change request'}
                            </Button>
                            <Button
                                type="button"
                                disabled={form.processing}

                                onClick={() => {
                                    form.reset();
                                    form.clearErrors();
                                }}
                            >
                                Cancel
                            </Button>
                        </div>
                    </form>
                ) : (
                    <div className="cp-actions client-foot">
                        <Button
                            variant="primary"
                            onClick={() => form.setData('decision', 'approved')}
                        >
                            <Check />
                            Approve
                        </Button>
                        <Button
                            onClick={() =>
                                form.setData('decision', 'changes_requested')
                            }
                        >
                            Request changes
                        </Button>
                    </div>
                )
            ) : (
                !canApprove && (
                    <small>
                        You can comment here. Only an approver can record a
                        decision.
                    </small>
                )
            )}
            <h2 className="client-foot">Feedback · {file.comments.length}</h2>
            <Discussion
                items={file.comments}
                endpoint={path + '/comments'}
                label="Add a comment"
            />
        </SharedPanel>
    );
}
