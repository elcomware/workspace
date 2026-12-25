import { useEffect, useRef, useState } from 'react';
import { useT } from '@/lib/i18n';
import { Button } from './Button';
import { uid, type Content } from './cmsModel';
import { cmsPreviewSource, cmsProofReady } from './cms-preview-proof';

/** Native content is sent only to the corresponding same-origin frame.
 * The public URL contains a random handshake token, never content. */
export function CmsNativePreview({
    url,
    kind,
    narrow,
    draft,
}: {
    url: string;
    kind: 'home' | 'story';
    narrow: boolean;
    draft?: Content;
}) {
    const { t } = useT();
    const frame = useRef<HTMLIFrameElement>(null);
    const [token, setToken] = useState(uid);
    const [ready, setReady] = useState(false);
    const [failed, setFailed] = useState(false);
    // Only a server-provided relative local URL is accepted. Never post
    // unsaved content to a frame navigated to a different origin.
    const source =
        typeof window === 'undefined'
            ? ''
            : cmsPreviewSource(
                  url,
                  window.location.origin,
                  draft ? token : undefined,
              );

    useEffect(() => {
        if (!draft || !source) return;
        const receive = (event: MessageEvent) => {
            const child = frame.current?.contentWindow;
            if (
                !child ||
                !cmsProofReady(event, child, window.location.origin, token)
            )
                return;
            child.postMessage(
                { layoutToken: token, proof: { id: kind, content: draft } },
                window.location.origin,
            );
            setReady(true);
            if (kind === 'story')
                requestAnimationFrame(() => {
                    frame.current?.contentDocument
                        ?.querySelector('#story')
                        ?.scrollIntoView();
                });
        };
        window.addEventListener('message', receive);
        return () => window.removeEventListener('message', receive);
    }, [draft, kind, source, token]);
    useEffect(() => {
        if (!source || ready) return;
        const timeout = window.setTimeout(() => setFailed(true), 12000);
        return () => window.clearTimeout(timeout);
    }, [source, ready, token]);

    if (!source)
        return (
            <div className="cms-proof-empty" role="status">
                {t('No published version for this language.')}
            </div>
        );
    return (
        <div className="cms-proof-site">
            {!ready && (
                <div className="cms-proof-load" role="status">
                    {failed ? (
                        <>
                            <span>
                                {t(
                                    'Unable to load this preview. Reopen the preview to retry.',
                                )}
                            </span>
                            <Button
                                size="sm"
                                onClick={() => {
                                    setReady(false);
                                    setFailed(false);
                                    setToken(uid());
                                }}
                            >
                                {t('Retry')}
                            </Button>
                        </>
                    ) : (
                        t('Preparing preview…')
                    )}
                </div>
            )}
            <iframe
                key={token}
                ref={frame}
                title={t('Homepage canvas')}
                src={source}
                className={narrow ? 'cms-phone' : ''}
                data-ready={ready}
                onLoad={() => {
                    if (!draft) setReady(true);
                }}
            />
        </div>
    );
}
