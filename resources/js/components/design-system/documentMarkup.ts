// Storage remains text, so that existing templates, field placeholders and revisions work.
// This parser accepts only our small set of marks. Unknown HTML stays visible as literal text.
export type Alignment = 'left' | 'center' | 'right' | 'justify';
export type Inline = {
    text: string;
    b?: boolean;
    i?: boolean;
    u?: boolean;
    s?: boolean;
    mark?: boolean;
    href?: string;
};
export type Line = {
    kind:
        | 'line'
        | 'heading'
        | 'subheading'
        | 'quote'
        | 'item'
        | 'number'
        | 'page'
        | 'space';
    align: Alignment;
    runs: Inline[];
    index: number;
    text: string;
};

export function validLink(raw: string) {
    const s = raw.trim();
    // Link guard: reject control characters and markup in URLs.
    // eslint-disable-next-line no-control-regex
    if (!s || s.length > 1500 || /[\s\u0000-\u001F<>"\\]/.test(s)) return '';
    if (/^mailto:[\w.%+-]+@[\w.-]+\.[a-z]{2,}$/i.test(s)) return s;
    if (!/^https?:\/\//i.test(s)) return '';
    try {
        const u = new URL(s);
        if (u.username || u.password || !u.hostname) return '';
        return u.href;
    } catch {
        return '';
    }
}
export const escaped = (s: string) =>
    s
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;');
const decode = (s: string) =>
    s
        .replaceAll('&lt;', '<')
        .replaceAll('&gt;', '>')
        .replaceAll('&quot;', '"')
        .replaceAll('&amp;', '&');
function inline(line: string) {
    const runs: Inline[] = [];
    const marks: Omit<Inline, 'text'> = {};
    let cursor = 0;
    function push(t: string) {
        if (t) runs.push({ ...marks, text: decode(t) });
    }
    for (const token of line.matchAll(
        /<(\/?)(b|i|u|s|mark|a)(?: href="([^"<>]{1,1500})")?>/g,
    )) {
        const [, closing, key, url] = token;
        // Parse precise, known forms. Other tags cannot contribute HTML attributes.
        if (url && (key !== 'a' || closing)) continue;
        if (!url && key === 'a' && !closing) continue;
        push(line.slice(cursor, token.index));
        if (key === 'a') marks.href = closing ? '' : validLink(decode(url));
        else marks[key as 'b' | 'i' | 'u' | 's' | 'mark'] = !closing;
        cursor = token.index! + token[0].length;
    }
    push(line.slice(cursor));
    return runs;
}
export function blocks(body: string): Line[] {
    let n = 0;
    return body.split(/\r?\n/).map((raw) => {
        const match = /^:(left|center|right|justify): /.exec(raw);
        const align = (match?.[1] ?? 'left') as Alignment;
        const line = raw.slice(match?.[0].length ?? 0);
        const prefix = /^(## |### |- |\d{1,5}\. |> )/.exec(line)?.[0] ?? '';
        const kind: Line['kind'] =
            prefix === '## '
                ? 'heading'
                : prefix === '### '
                  ? 'subheading'
                  : prefix === '- '
                    ? 'item'
                    : prefix === '> '
                      ? 'quote'
                      : prefix
                        ? 'number'
                        : line.trim() === '---'
                          ? 'page'
                          : !line.trim()
                            ? 'space'
                            : 'line';
        const runs = inline(line.slice(prefix.length));
        n = kind === 'number' ? n + 1 : 0;
        return {
            kind,
            align,
            index: n,
            runs,
            text:
                (kind === 'item' ? '• ' : kind === 'number' ? n + '. ' : '') +
                runs.map((r) => r.text).join(''),
        };
    });
}
export const plainBody = (body: string) =>
    blocks(body)
        .map((l) => (l.kind === 'page' ? '' : l.text))
        .join('\n');

function inlineHTML(r: Inline) {
    let value = escaped(r.text);
    for (const tag of ['b', 'i', 'u', 's', 'mark'] as const) {
        if (r[tag]) value = '<' + tag + '>' + value + '</' + tag + '>';
    }
    if (r.href)
        value =
            '<a href="' +
            escaped(r.href) +
            '" target="_blank" rel="noopener noreferrer">' +
            value +
            '</a>';
    return value;
}

// Only generated elements are emitted. All text and URL attributes are escaped, including
// merge field values supplied by other departments. Never treat user input as HTML.
export function bodyHTML(
    body: string,
    mode: 'edit' | 'read' | 'email' = 'read',
) {
    const out: string[] = [];
    let list = '';
    function endList() {
        if (list) out.push('</' + list + '>');
        list = '';
    }
    for (const l of blocks(body)) {
        const next = l.kind === 'item' ? 'ul' : l.kind === 'number' ? 'ol' : '';
        if (next !== list) {
            endList();
            if (next) {
                list = next;
                out.push('<' + list + '>');
            }
        }
        if (l.kind === 'page') {
            out.push(
                mode === 'edit'
                    ? '<hr>'
                    : mode === 'email'
                      ? '<hr>'
                      : '<div class="ds-break">Page break</div>',
            );
            continue;
        }
        const tag = list
            ? 'li'
            : l.kind === 'heading'
              ? 'h3'
              : l.kind === 'subheading'
                ? 'h4'
                : l.kind === 'quote'
                  ? 'blockquote'
                  : 'p';
        const attributes =
            l.align === 'left' ? '' : ' style="text-align:' + l.align + '"';
        const content = l.runs.map(inlineHTML).join('') || '<br>';
        out.push('<' + tag + attributes + '>' + content + '</' + tag + '>');
    }
    endList();
    return out.join('');
}

export function hasRichMarkup(value: string) {
    return /^(?:###? |\d{1,5}\. |- |> |---$|:(?:center|left|right|justify): )|<(?:b|i|u|s|mark)>|<a href="[^"<>]{1,1500}">|&(?:lt|gt|amp|quot);/m.test(
        value,
    );
}
