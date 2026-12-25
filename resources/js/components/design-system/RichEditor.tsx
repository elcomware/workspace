import { useFormat } from '@/lib/format';
import { msg, useT } from '@/lib/i18n';
import {
    useId,
    useLayoutEffect,
    useRef,
    useState,
    type ReactNode,
    type CSSProperties,
} from 'react';
import {
    AlignCenter,
    AlignJustify,
    AlignLeft,
    AlignRight,
    Bold,
    Code2,
    Eraser,
    FileDown,
    Highlighter,
    Italic,
    Link2,
    List,
    ListOrdered,
    Maximize2,
    Minimize2,
    Redo2,
    Strikethrough,
    Underline,
    Undo2,
    Unlink,
    X,
    type LucideIcon,
} from 'lucide-react';
import { bodyHTML, escaped, plainBody, validLink } from './documentMarkup';

export function RichText({
    value,
    className = '',
}: {
    value: string;
    className?: string;
}) {
    return (
        <div
            dir="auto"
            className={'ew-prose ' + className}
            dangerouslySetInnerHTML={{ __html: bodyHTML(value) }}
        />
    );
}

// Convert the browser's editing DOM into the same conservative format as templates.
// Every tag, style and link is reconstructed. Raw innerHTML is never persisted.
function markedText(t: Node, root: HTMLElement) {
    let text = escaped(
        (t.textContent ?? '').replaceAll('\u00a0', ' '),
    ).replaceAll('&quot;', '"');
    const tags = new Set<string>();
    let link = '';
    for (let el = t.parentElement; el && el !== root; el = el.parentElement) {
        const tag = el.tagName;
        const style = el.style;
        if (
            tag === 'B' ||
            tag === 'STRONG' ||
            style.fontWeight === 'bold' ||
            +style.fontWeight >= 600
        )
            tags.add('b');
        if (tag === 'I' || tag === 'EM' || style.fontStyle === 'italic')
            tags.add('i');
        if (tag === 'U' || style.textDecoration.includes('underline'))
            tags.add('u');
        if (
            tag === 'S' ||
            tag === 'STRIKE' ||
            style.textDecoration.includes('line-through')
        )
            tags.add('s');
        if (
            tag === 'MARK' ||
            (style.backgroundColor &&
                !['transparent', 'rgba(0, 0, 0, 0)'].includes(
                    style.backgroundColor,
                ))
        )
            tags.add('mark');
        if (tag === 'A') link = validLink(el.getAttribute('href') ?? '');
    }
    for (const tag of tags) text = '<' + tag + '>' + text + '</' + tag + '>';
    return link ? '<a href="' + escaped(link) + '">' + text + '</a>' : text;
}
const blockTags = new Set([
    'P',
    'DIV',
    'H3',
    'H4',
    'BLOCKQUOTE',
    'LI',
    'UL',
    'OL',
]);
export function readEditor(root: HTMLElement) {
    const lines: string[] = [];
    function group(el: HTMLElement, inherited = '', previous = '') {
        const tag = el.tagName;
        const align =
            el.style.textAlign || el.getAttribute('align') || previous;
        const alignment = ['center', 'right', 'justify'].includes(align)
            ? ':' + align + ': '
            : '';
        const prefix =
            tag === 'LI'
                ? el.parentElement?.tagName === 'OL'
                    ? '1. '
                    : '- '
                : tag === 'H3'
                  ? '## '
                  : tag === 'H4'
                    ? '### '
                    : tag === 'BLOCKQUOTE'
                      ? '> '
                      : inherited;
        const start = lines.length;
        let buffer = '';
        const flush = () => {
            lines.push(alignment + prefix + buffer);
            buffer = '';
        };
        function collect(node: Node) {
            if (node.nodeType === Node.TEXT_NODE) {
                buffer += markedText(node, root);
                return;
            }
            if (!(node instanceof HTMLElement)) return;
            if (node.tagName === 'BR') {
                if (node.nextSibling) flush();
            } else if (node.tagName === 'HR') {
                if (buffer) flush();
                lines.push('---');
            } else if (blockTags.has(node.tagName)) {
                if (buffer) flush();
                group(node, prefix, align);
            } else {
                node.childNodes.forEach(collect);
            }
        }
        el.childNodes.forEach(collect);
        if (buffer || lines.length === start) flush();
    }
    group(root);
    return lines.join('\n');
}

const marks: [string, string, LucideIcon][] = [
    ['bold', msg('Bold'), Bold],
    ['italic', msg('Italic'), Italic],
    ['underline', msg('Underline'), Underline],
    ['strikeThrough', msg('Strikethrough'), Strikethrough],
    ['hiliteColor', msg('Highlight'), Highlighter],
];
const alignments: [string, string, LucideIcon][] = [
    ['justifyLeft', msg('Align left'), AlignLeft],
    ['justifyCenter', msg('Centre text'), AlignCenter],
    ['justifyRight', msg('Align right'), AlignRight],
    ['justifyFull', msg('Justify'), AlignJustify],
];
const lists: [string, string, LucideIcon][] = [
    ['insertUnorderedList', msg('Bulleted list'), List],
    ['insertOrderedList', msg('Numbered list'), ListOrdered],
];
const all = [...marks, ...lists, ...alignments];
const shortcuts: Record<string, string> = {
    Bold: 'Ctrl+B',
    Italic: 'Ctrl+I',
    Underline: 'Ctrl+U',
    Undo: 'Ctrl+Z',
    Redo: 'Ctrl+Shift+Z',
    'Insert link': 'Ctrl+K',
};
const styles = [
    ['p', msg('Paragraph')],
    ['h3', msg('Heading')],
    ['h4', msg('Subheading')],
    ['blockquote', msg('Quotation')],
];
const isMac =
    typeof navigator !== 'undefined' &&
    /Mac|iPhone|iPad/.test(navigator.platform);

interface EditorProps {
    value: string;
    onChange: (value: string) => void;
    heading?: ReactNode;
    label?: string;
    maxLength?: number;
    mergeFields?: string[];
    typeface?: string;
    pageBreaks?: boolean;
    compact?: boolean;
}
export function RichEditor({
    value,
    onChange,
    heading,
    label,
    maxLength = 24000,
    mergeFields = [],
    typeface,
    pageBreaks = false,
    compact = false,
}: EditorProps) {
    const formatter = useFormat();
    const { t, tc } = useT();
    const editorLabel = label ?? t('Document text');
    const id = useId();
    const editor = useRef<HTMLDivElement>(null);
    const area = useRef<HTMLDivElement>(null);
    const range = useRef<Range | null>(null);
    const previous = useRef<string | undefined>(undefined);
    const urlInput = useRef<HTMLInputElement>(null);
    const [source, showSource] = useState(false);
    const [expanded, enlarge] = useState(false);
    const [active, setActive] = useState<string[]>([]);
    const [style, setStyle] = useState('p');
    const [url, changeURL] = useState<string | null>(null);
    const [problem, warn] = useState('');
    const [selectedCount, count] = useState(0);
    const plain = plainBody(value);
    const countWords = (s: string) =>
        s.trim().split(/\s+/).filter(Boolean).length;
    const words = countWords(plain);
    useLayoutEffect(() => {
        const root = area.current;
        if (!root) {
            previous.current = undefined;
            range.current = null;
            return;
        }
        // Do not replace the live DOM on each keystroke. That would erase history and move the caret.
        if (value !== previous.current) {
            root.innerHTML = bodyHTML(value, 'edit');
            previous.current = value;
            range.current = null;
            setActive([]);
            setStyle('p');
            count(0);
            changeURL(null);
        }
    }, [value, source]);
    useLayoutEffect(() => {
        if (!expanded) return;
        const box = editor.current!;
        // The native top layer keeps the writing surface above sticky headers even inside dashboards.
        if (typeof box.showPopover === 'function') {
            box.setAttribute('popover', 'manual');
            box.showPopover();
        }
        const old = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        return () => {
            document.body.style.overflow = old;
            box.removeAttribute('popover');
        };
    }, [expanded]);
    useLayoutEffect(() => {
        if (url !== null) urlInput.current?.focus();
    }, [url === null]);
    useLayoutEffect(() => {
        if (source) return;
        const update = () => {
            const selection = window.getSelection();
            const root = area.current;
            if (
                !selection ||
                !selection.rangeCount ||
                !root?.contains(selection.anchorNode) ||
                !root.contains(selection.focusNode)
            )
                return;
            range.current = selection.getRangeAt(0).cloneRange();
            const node = selection.anchorNode!;
            const el = node instanceof Element ? node : node.parentElement;
            const link = el?.closest('a');
            const block = el
                ?.closest('h3,h4,p,blockquote')
                ?.tagName.toLowerCase();
            setStyle(block || 'p');
            const flags = all
                .map(([cmd]) => cmd)
                .filter((cmd) => document.queryCommandState(cmd));
            if (link) flags.push('createLink');
            if (el?.closest('mark,span[style*="background-color"]'))
                flags.push('hiliteColor');
            setActive(flags);
            count(countWords(selection.toString()));
        };
        document.addEventListener('selectionchange', update);
        return () => document.removeEventListener('selectionchange', update);
    }, [source]);
    function restore() {
        const root = area.current;
        if (!root) return;
        const live = window.getSelection();
        const saved =
            document.activeElement === root &&
            live?.rangeCount &&
            root.contains(live.getRangeAt(0).commonAncestorContainer)
                ? live.getRangeAt(0).cloneRange()
                : range.current;
        root.focus({ preventScroll: true });
        const sel = window.getSelection();
        if (!sel) return;
        const r =
            saved && root.contains(saved.commonAncestorContainer)
                ? saved
                : document.createRange();
        if (r !== saved) {
            r.selectNodeContents(root);
            r.collapse(false);
        }
        sel.removeAllRanges();
        sel.addRange(r);
    }
    function sync() {
        const root = area.current;
        if (!root) return;
        const next = readEditor(root);
        if (next.length > maxLength) {
            warn(
                msg(
                    'That edit exceeds the character limit. Shorten the selection or paste less text.',
                ),
            );
            root.innerHTML = bodyHTML(value, 'edit');
            range.current = null;
            return;
        }
        if (next !== previous.current) {
            warn('');
            previous.current = next;
            onChange(next);
        }
        const sel = window.getSelection();
        if (
            sel?.rangeCount &&
            root.contains(sel.getRangeAt(0).commonAncestorContainer)
        )
            range.current = sel.getRangeAt(0).cloneRange();
    }
    // Browser-native editing keeps Ctrl+Z, IME input and keyboard selection in one history.
    function run(cmd: string, arg = '') {
        restore();
        document.execCommand(cmd, false, arg);
        sync();
    }
    function linkPanel() {
        if (url !== null) {
            changeURL(null);
            warn('');
            restore();
            return;
        }
        restore();
        const r = window.getSelection()?.getRangeAt(0);
        const el = r?.startContainer;
        const anchor = (
            el instanceof Element ? el : el?.parentElement
        )?.closest('a');
        if (anchor && r?.collapsed) {
            const selected = document.createRange();
            selected.selectNodeContents(anchor);
            range.current = selected;
        } else if (r) range.current = r.cloneRange();
        changeURL(anchor?.getAttribute('href') ?? '');
    }
    function applyLink() {
        const href = validLink(url ?? '');
        if (!href)
            return warn(msg('Enter a full http, https or mailto address.'));
        restore();
        const sel = window.getSelection();
        if (!sel || sel.isCollapsed) {
            const html =
                '<a href="' + escaped(href) + '">' + escaped(href) + '</a>';
            document.execCommand('insertHTML', false, html);
        } else document.execCommand('createLink', false, href);
        changeURL(null);
        warn('');
        sync();
    }
    function control(
        key: string,
        Icon: LucideIcon,
        fn: () => void,
        pressed?: boolean,
    ) {
        const title = t(key);
        const shortcut = shortcuts[key]?.replace('Ctrl', isMac ? '⌘' : 'Ctrl');
        return (
            <button
                key={key}
                type="button"
                aria-label={title}
                aria-pressed={pressed}
                title={title + (shortcut ? ' (' + shortcut + ')' : '')}
                onMouseDown={(e) => e.preventDefault()}
                onClick={fn}
            >
                <Icon aria-hidden size={16} />
            </button>
        );
    }
    function tools(commands: typeof all) {
        return (
            <div className="re-set">
                {commands.map(([cmd, name, icon]) =>
                    control(
                        name,
                        icon,
                        () => {
                            if (cmd === 'hiliteColor')
                                run(
                                    cmd,
                                    active.includes(cmd)
                                        ? 'transparent'
                                        : '#fae3a2',
                                );
                            else run(cmd);
                        },
                        active.includes(cmd),
                    ),
                )}
            </div>
        );
    }
    return (
        <div
            ref={editor}
            role={expanded ? 'dialog' : undefined}
            aria-modal={expanded || undefined}
            aria-label={
                expanded
                    ? t(':label focus mode', { label: editorLabel })
                    : undefined
            }
            className={'ew-editor' + (expanded ? ' re-large' : '')}
            onKeyDown={(e) => {
                if (expanded && e.key === 'Tab') {
                    const tabbable =
                        e.currentTarget.querySelectorAll<HTMLElement>(
                            'button,select,input,textarea,[contenteditable=true]',
                        );
                    const first = tabbable[0],
                        last = tabbable[tabbable.length - 1];
                    if (e.shiftKey && e.target === first) {
                        e.preventDefault();
                        last.focus();
                    } else if (!e.shiftKey && e.target === last) {
                        e.preventDefault();
                        first.focus();
                    }
                }
                if (e.key === 'Escape') {
                    if (url !== null) linkPanel();
                    else enlarge(false);
                }
            }}
        >
            {!compact && (
                <div className="re-bar">
                    {heading ?? <span id={id}>{editorLabel}</span>}
                    <div className="re-set">
                        {control(
                            msg('Source mode'),
                            Code2,
                            () => {
                                showSource(!source);
                                changeURL(null);
                                warn('');
                            },
                            source,
                        )}
                        {control(
                            expanded
                                ? msg('Exit focus mode')
                                : msg('Focus mode'),
                            expanded ? Minimize2 : Maximize2,
                            () => enlarge(!expanded),
                            expanded,
                        )}
                    </div>
                </div>
            )}
            {source ? (
                <div className="re-code">
                    <p>
                        {t(
                            'Use ## for headings, - for bullets and 1. for numbered lists. Supported tags include b, i, u, s, mark and a.',
                        )}
                    </p>
                    <textarea
                        aria-label={t(':label source', { label: editorLabel })}
                        value={value}
                        maxLength={maxLength}
                        onChange={(e) => onChange(e.target.value)}
                    />
                </div>
            ) : (
                <>
                    <div
                        className="re-tools"
                        role="group"
                        aria-label={t('Formatting')}
                    >
                        {!compact && (
                            <div className="re-set">
                                {control(msg('Undo'), Undo2, () => run('undo'))}
                                {control(msg('Redo'), Redo2, () => run('redo'))}
                            </div>
                        )}
                        {!compact && (
                            <select
                                aria-label={t('Paragraph style')}
                                value={style}
                                onChange={(e) =>
                                    run('formatBlock', e.target.value)
                                }
                            >
                                {styles.map(([tag, name]) => (
                                    <option value={tag} key={tag}>
                                        {t(name)}
                                    </option>
                                ))}
                            </select>
                        )}
                        {tools(marks)}
                        {tools(lists)}
                        {!compact && tools(alignments)}
                        <div className="re-set">
                            {control(
                                msg('Insert link'),
                                Link2,
                                linkPanel,
                                url !== null || active.includes('createLink'),
                            )}
                            {control(msg('Remove link'), Unlink, () =>
                                run('unlink'),
                            )}
                            {pageBreaks &&
                                control(msg('Page break'), FileDown, () =>
                                    run('insertHorizontalRule'),
                                )}
                            {control(msg('Clear formatting'), Eraser, () =>
                                run('removeFormat'),
                            )}
                        </div>
                        {mergeFields.length > 0 && (
                            <select
                                aria-label={t('Insert a merge field')}
                                value=""
                                onChange={(e) => {
                                    if (e.target.value)
                                        run(
                                            'insertText',
                                            '{{' + e.target.value + '}}',
                                        );
                                }}
                            >
                                <option value="">{t('Insert field')}</option>
                                {mergeFields.map((k) => (
                                    <option key={k} value={k}>
                                        {k}
                                    </option>
                                ))}
                            </select>
                        )}
                    </div>
                    {url !== null && (
                        <div className="re-link">
                            <input
                                ref={urlInput}
                                type="url"
                                placeholder="https://…"
                                aria-label={t('Link address')}
                                value={url}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter') {
                                        e.preventDefault();
                                        applyLink();
                                    }
                                }}
                                onChange={(e) => changeURL(e.target.value)}
                            />
                            <button type="button" onClick={applyLink}>
                                {t('Apply link')}
                            </button>
                            {control(msg('Cancel link'), X, linkPanel)}
                        </div>
                    )}
                    <div
                        ref={area}
                        className="re-pad ew-prose"
                        dir="auto"
                        contentEditable
                        role="textbox"
                        aria-multiline="true"
                        aria-labelledby={heading || compact ? undefined : id}
                        aria-label={
                            heading || compact ? editorLabel : undefined
                        }
                        spellCheck
                        style={{ '--re-type': typeface } as CSSProperties}
                        onInput={sync}
                        onDrop={(e) => e.preventDefault()}
                        onPaste={(e) => {
                            e.preventDefault();
                            document.execCommand(
                                'insertText',
                                false,
                                e.clipboardData.getData('text/plain'),
                            );
                            sync();
                        }}
                        onKeyDown={(e) => {
                            if (
                                (e.metaKey || e.ctrlKey) &&
                                e.key.toLowerCase() === 'k'
                            ) {
                                e.preventDefault();
                                e.stopPropagation();
                                linkPanel();
                            }
                        }}
                    />
                </>
            )}
            {problem && (
                <p className="re-warning" role="alert">
                    {t(problem)}
                </p>
            )}
            <div className="re-count">
                <span>
                    {selectedCount && !source
                        ? t(':count selected', {
                              count: formatter.number(selectedCount),
                          }) + ' · '
                        : ''}
                    {tc(':number word|:number words', words, {
                        number: formatter.number(words),
                    })}
                </span>
                <span>
                    {formatter.number(value.length)} /{' '}
                    {formatter.number(maxLength)}
                </span>
            </div>
        </div>
    );
}
