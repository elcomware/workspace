import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { useT } from '@/lib/i18n';
import type { Layout } from './site-pages';
import { uid } from './site-pages';
import {
    matchesPreviewSender,
    parseCanvasSelection,
    type CanvasView,
} from '@/pages/site/lib/canvas-bridge';

export type Device = 'desktop' | 'tablet' | 'mobile';
export type CanvasZoom = 'fit' | '50' | '75' | '100';
export const deviceWidth: Record<Device, number> = {
    desktop: 1280,
    tablet: 768,
    mobile: 390,
};

/** The website's own renderer, with the same styles and effective viewport as
 * full preview. Only a trusted, ready iframe receives the in-memory draft. */
export function PageCanvas({
    url,
    draft,
    selectedId,
    focus,
    device,
    zoom,
    onSelect,
}: {
    url: string;
    draft?: Layout;
    selectedId: string;
    focus: boolean;
    device: Device;
    zoom: CanvasZoom;
    onSelect: (id: string) => void;
}) {
    const { t } = useT();
    const desk = useRef<HTMLDivElement>(null);
    const frame = useRef<HTMLIFrameElement>(null);
    const [token] = useState(uid);
    const [source, setSource] = useState('');
    const [ready, setReady] = useState(false);
    const [failed, setFailed] = useState(false);
    const [retry, setRetry] = useState(0);
    const [room, setRoom] = useState({ width: 0, height: 0 });
    const readyRef = useRef(false);
    const latest = useRef({ draft, selectedId, focus, onSelect });
    latest.current = { draft, selectedId, focus, onSelect };
    const native = draft !== undefined;
    const width = deviceWidth[device];
    const scale =
        zoom === 'fit'
            ? Math.min(1, (room.width || width) / width)
            : Number(zoom) / 100;

    useLayoutEffect(() => {
        const element = desk.current;
        if (!element) return;
        const measure = () =>
            setRoom({
                width: element.clientWidth,
                height: element.clientHeight,
            });
        const observer = new ResizeObserver(measure);
        observer.observe(element);
        measure();
        return () => observer.disconnect();
    }, []);

    const send = () => {
        const item = latest.current;
        if (!item.draft || !readyRef.current) return;
        const canvas: CanvasView = {
            selected: item.selectedId || null,
            focus: item.focus && Boolean(item.selectedId),
        };
        frame.current?.contentWindow?.postMessage(
            { layoutToken: token, layout: item.draft, canvas },
            location.origin,
        );
    };
    useEffect(() => {
        if (!native) {
            setSource(url);
            return;
        }
        function receive(event: MessageEvent) {
            const child = frame.current?.contentWindow;
            if (
                !child ||
                event.source !== child ||
                event.origin !== location.origin
            )
                return;
            if (event.data?.layoutReady === token) {
                readyRef.current = true;
                send();
                return;
            }
            if (!matchesPreviewSender(event, child, location.origin, token))
                return;
            if (event.data?.canvasRendered === true) {
                setReady(true);
                setFailed(false);
            }
            const id = parseCanvasSelection(
                event.data,
                latest.current.draft?.blocks.map((block) => block.id) ?? [],
            );
            if (id) latest.current.onSelect(id);
        }
        // Install the listener before setting src, including for fast cached pages.
        window.addEventListener('message', receive);
        setSource(
            url +
                (url.includes('?') ? '&' : '?') +
                new URLSearchParams({ 'layout-preview': token }),
        );
        const timeout = window.setTimeout(() => setFailed(true), 15000);
        return () => {
            window.removeEventListener('message', receive);
            window.clearTimeout(timeout);
            readyRef.current = false;
        };
        // URL is keyed by parent; draft updates use the separate effect below.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [native, token, url, retry]);
    useEffect(() => {
        send();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [draft, selectedId, focus]);

    const hidden = Boolean(
        draft?.blocks.find(
            (block) => block.id === selectedId && !block.visible,
        ),
    );
    const height = Math.max(400, (room.height || 600) / Math.max(scale, 0.25));
    return (
        <div className="pg-canvas-body">
            {!native && (
                <p className="pg-canvas-notice">
                    {t(
                        'Saved page only. Save your draft to refresh this preview.',
                    )}
                </p>
            )}
            {native && focus && hidden && (
                <p className="pg-canvas-notice">
                    {t(
                        'This section is hidden on the website. Show it to see it in the canvas.',
                    )}
                </p>
            )}
            <div ref={desk} className="pg-real-desk">
                {native && !ready && (
                    <div className="pg-frame-loading" role="status">
                        {failed
                            ? t(
                                  'The canvas could not load. Open live preview or select the page again.',
                              )
                            : t('Loading page canvas…')}
                        {failed && (
                            <button
                                type="button"
                                className="pg-action"
                                onClick={() => {
                                    setReady(false);
                                    setFailed(false);
                                    readyRef.current = false;
                                    setRetry((value) => value + 1);
                                }}
                            >
                                {t('Try again')}
                            </button>
                        )}
                    </div>
                )}
                {source && (
                    <iframe
                        key={retry}
                        ref={frame}
                        className="pg-real-frame"
                        data-device={device}
                        data-ready={!native || ready}
                        title={t('Page canvas')}
                        src={source}
                        sandbox="allow-same-origin allow-scripts"
                        style={{
                            width,
                            height,
                            zoom: scale,
                            visibility: native && !ready ? 'hidden' : undefined,
                        }}
                    />
                )}
            </div>
        </div>
    );
}
