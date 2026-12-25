import { useEffect, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Glyph } from './Glyph';
import { icons } from '../lib/icons';
import type { Lang, PublicEntry } from '../lib/model';
import {
    catalogueOfferAction,
    imageURL,
    pageHref,
    type Layout,
    type PageBlock,
} from '../lib/page-blocks';
import { localDownload, downloads, downloadPath } from '../lib/resources';
import {
    matchesPreviewSender,
    parseCanvasView,
    parseCanvasSelection,
    parsePreviewLayout,
    type CanvasView,
} from '../lib/canvas-bridge';
import '@styles/site/pageBlocks.css';

export type Article = {
    title: string;
    description?: string | null;
    blocks: PageBlock[];
};

export function Section({
    block,
    lang,
    allowCatalogueOffer = false,
    canvas,
}: {
    block: PageBlock;
    lang: Lang;
    allowCatalogueOffer?: boolean;
    canvas?: CanvasView;
}) {
    // Live CTA links resolve only against the current published tenant feed.
    const live = usePage<{ entries?: PublicEntry[] }>().props.entries;
    if (!block.visible || block.kind === 'built-in') return null;
    const { en, icon, kind, tone, pattern, flipped } = block;
    const copy = block[lang];
    const marker = copy.marker || en.marker;
    const title = copy.title || en.title;
    const text = copy.text || en.text;
    const offerCode = block.offerCode;
    const offer =
        allowCatalogueOffer &&
        kind === 'callout' &&
        offerCode &&
        /^[a-z0-9][a-z0-9-]{0,79}$/.test(offerCode)
            ? live?.find(
                  (entry) =>
                      entry.kind === 'offer' &&
                      entry.published &&
                      entry.id === offerCode,
              )?.published
            : undefined;
    const action =
        copy.action || en.action || (offer ? catalogueOfferAction(lang) : '');
    const documentId =
        /^\/media\/slot\/site\.download\.([a-z-]+)\.(en|fr|ar)$/.exec(
            block.href,
        )?.[1];
    const document =
        kind === 'download' && documentId
            ? downloads.find((item) => item.id === documentId)
            : undefined;
    const documentPreview = document ? downloadPath(document, lang, true) : '';
    const image =
        block.media?.[0]?.url || imageURL(block.image) || documentPreview;
    const service = offer?.service;
    const link = offerCode
        ? offer
            ? '/' +
              lang +
              '/contact/?' +
              new URLSearchParams({
                  offers: offerCode,
                  ...([
                      'identity',
                      'technology',
                      'environment',
                      'unsure',
                  ].includes(service ?? '') && service
                      ? { service }
                      : {}),
              }).toString()
            : ''
        : pageHref(block.href, lang);
    if (offerCode && !link && !marker && !title && !text.trim() && !image)
        return null;
    const download =
        link.startsWith('/downloads/') ||
        link.startsWith('/media/slot/site.download.');
    return (
        <section
            className="pbx-section"
            id={block.anchor || undefined}
            data-align={block.align}
            data-spacing={block.spacing}
            data-editor-block={canvas ? block.id : undefined}
            data-editor-selected={canvas?.selected === block.id || undefined}
            data-editor-label={
                canvas ? title || marker || undefined : undefined
            }
            tabIndex={canvas ? 0 : undefined}
            data-pbx="section"
            data-kind={kind}
            data-tone={tone}
            data-pattern={pattern}
        >
            <div
                className="wrap pbx-inner"
                data-photo={image ? 'true' : undefined}
                data-flip={flipped || undefined}
            >
                <div className="pbx-body">
                    {(marker || icon) && (
                        <div className="pbx-label">
                            {Object.hasOwn(icons, icon) && (
                                <Glyph name={icon} />
                            )}
                            {marker}
                        </div>
                    )}
                    {title && <h2 className="pbx-heading">{title}</h2>}
                    {text
                        .trim()
                        .split(/\n\s*\n/)
                        .map((part, i) => {
                            if (!part.trim()) return null;
                            const lines = part.split('\n');
                            return lines.every((line) =>
                                line.startsWith('- '),
                            ) ? (
                                <ul className="pbx-list" key={i}>
                                    {lines.map((line, j) => (
                                        <li className="pbx-line" key={j}>
                                            {line.slice(2)}
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <p key={i} className="pbx-text">
                                    {part}
                                </p>
                            );
                        })}
                    {action && link && (
                        <a
                            className="btn pbx-action"
                            href={localDownload(link, lang, lang)}
                            download={download}
                            rel={
                                kind === 'download' && !download
                                    ? 'noreferrer'
                                    : undefined
                            }
                        >
                            <Glyph name={download ? 'cloud' : 'arrow'} />
                            {action}
                        </a>
                    )}
                </div>
                {image && (
                    <figure
                        className="pbx-photo"
                        data-document={
                            documentPreview && image === documentPreview
                                ? true
                                : undefined
                        }
                    >
                        {(block.media?.length
                            ? block.media
                            : [{ id: 0, url: image }]
                        ).map((file) => (
                            <img
                                key={file.id}
                                src={file.url}
                                alt={copy.alt || en.alt}
                                loading="lazy"
                            />
                        ))}{' '}
                    </figure>
                )}
            </div>
        </section>
    );
}

// Only the builder's same-origin frame receives unsaved edits, never a public endpoint.
export function useBuilderPreview(home = false) {
    const [state, setState] = useState<{
        layout?: Layout;
        canvas?: CanvasView;
    }>({});
    const current = useRef<{ layout?: Layout; canvas?: CanvasView }>({});
    useEffect(() => {
        if (window.parent === window) return;
        const params = new URLSearchParams(location.search);
        const token = params.get('layout-preview');
        const slug = home ? '/' : params.get('slug');
        if (!token || token.length > 128 || !slug) return;
        function receive(event: MessageEvent) {
            if (
                !matchesPreviewSender(
                    event,
                    window.parent,
                    location.origin,
                    token!,
                )
            )
                return;
            const layout = parsePreviewLayout(
                event.data.layout,
                home ? '/' : '/' + slug,
            );
            if (!layout) return;
            const canvas =
                event.data.canvas === undefined
                    ? undefined
                    : parseCanvasView(
                          event.data.canvas,
                          layout.blocks.map((block) => block.id),
                      );
            if (canvas === null) return;
            const next = { layout, canvas };
            current.current = next;
            setState(next);
        }
        function select(event: Event) {
            const canvas = current.current.canvas;
            if (canvas) {
                if (
                    event instanceof KeyboardEvent &&
                    !['Enter', ' '].includes(event.key)
                )
                    return;
                const closest =
                    event.target instanceof Element
                        ? event.target.closest<HTMLElement>(
                              '[data-editor-block]',
                          )
                        : null;
                event.preventDefault();
                event.stopImmediatePropagation();
                const id = parseCanvasSelection(
                    { canvasSelect: closest?.dataset.editorBlock },
                    current.current.layout?.blocks.map((block) => block.id) ??
                        [],
                );
                if (id)
                    window.parent.postMessage(
                        { layoutToken: token, canvasSelect: id },
                        location.origin,
                    );
                return;
            }
            // Full preview retains the existing link/form navigation guard.
            if (
                event.type === 'submit' ||
                (event.type === 'click' &&
                    event.target instanceof Element &&
                    event.target.closest('a'))
            ) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
        }
        window.addEventListener('message', receive);
        document.addEventListener('click', select, true);
        document.addEventListener('submit', select, true);
        document.addEventListener('keydown', select, true);
        window.parent.postMessage({ layoutReady: token }, location.origin);
        return () => {
            window.removeEventListener('message', receive);
            document.removeEventListener('click', select, true);
            document.removeEventListener('submit', select, true);
            document.removeEventListener('keydown', select, true);
        };
    }, [home]);
    const selected = state.canvas?.selected;
    const focused = state.canvas?.focus;
    const editing = Boolean(state.canvas);
    // The page is a selectable design surface, never an operable public form.
    // Keep the real markup/style, but remove interactive descendants from the
    // keyboard order. The section itself remains keyboard-selectable.
    useEffect(() => {
        if (!editing) return;
        const controls = Array.from(
            document.querySelectorAll<HTMLElement>(
                '[data-editor-block] :is(a,button,form,input,select,textarea,[contenteditable])',
            ),
        ).filter((element) => !element.inert);
        controls.forEach((element) => {
            element.inert = true;
        });
        return () =>
            controls.forEach((element) => {
                element.inert = false;
            });
    }, [editing, state.layout, focused]);

    useEffect(() => {
        if (!editing) return;
        const token = new URLSearchParams(location.search).get(
            'layout-preview',
        );
        const frame = requestAnimationFrame(() => {
            const element = selected
                ? Array.from(
                      document.querySelectorAll<HTMLElement>(
                          '[data-editor-block]',
                      ),
                  ).find((node) => node.dataset.editorBlock === selected)
                : undefined;
            element?.scrollIntoView({ block: 'nearest' });
            if (token && window.parent !== window)
                window.parent.postMessage(
                    { layoutToken: token, canvasRendered: true },
                    location.origin,
                );
        });
        return () => cancelAnimationFrame(frame);
    }, [selected, focused, editing]);
    return state;
}

export function usePreview(home = false) {
    return useBuilderPreview(home).layout;
}
