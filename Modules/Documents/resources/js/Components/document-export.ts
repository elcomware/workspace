import { type Formatter } from '@/lib/format';
import {
    blocks,
    bodyHTML,
    plainBody,
    type Inline,
    type Line,
} from '@/components/design-system/documentMarkup';
import {
    markURL,
    officialLogoCrop,
    officialWordmarkOffset,
    separateOrganisationName,
    usesOfficialLockup,
    type Draft,
} from './document-brand';

const encoder = new TextEncoder();
function stripXmlControls(s: string): string {
    let out = '';
    for (let i = 0; i < s.length; i += 1) {
        const c = s.charCodeAt(i);
        if (c === 0x09 || c === 0x0a || c === 0x0d || c >= 0x20) {
            out += s[i];
        }
    }
    return out;
}

const xml = (s: string) =>
    stripXmlControls(s)
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&apos;');

const encoded = (s: string) => {
    const bytes = encoder.encode(s);
    let data = '';
    for (let n = 0; n < bytes.length; n += 16000)
        data += String.fromCharCode(...bytes.subarray(n, n + 16000));
    return btoa(data);
};

const wrapBase64 = (s: string) => s.match(/.{1,76}/g)?.join('\r\n') ?? '';

export const dateLabel = (formatter: Formatter, s: string) =>
    s && Number.isFinite(Date.parse(s)) ? formatter.date(s) : '';

export function plainText(formatter: Formatter, d: Draft) {
    const { brand } = d;
    return [
        brand.organisation,
        ...(usesOfficialLockup(brand) && brand.tagline ? [brand.tagline] : []),
        brand.address,
        brand.contact,
        '',
        [d.reference, dateLabel(formatter, d.date)]
            .filter(Boolean)
            .join('   ·   '),
        d.recipient,
        d.title,
        '',
        plainBody(d.body),
        '',
        d.closing,
        d.signer,
        d.role,
        '',
        brand.footer,
    ].join('\n');
}

export const downloadDraft = (title: string, ext: string, data: Blob) => {
    const link = document.createElement('a');
    link.download =
        (title.replace(/[^\p{L}\p{N}_-]+/gu, '-').slice(0, 72) || 'elcomware') +
        '.' +
        ext;
    link.href = URL.createObjectURL(data);
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 30000);
};

export async function rasterLogo(
    src: string,
    compactWord = false,
    official = false,
): Promise<string> {
    if (!src) return '';
    const img = new Image();
    img.src = src;
    await img.decode();
    if (!img.naturalHeight || !img.naturalWidth) throw Error('Invalid image');
    // Match the Studio's cropped official SVG, while leaving custom logos intact.
    const { x, y, w, h, width, height } = officialLogoCrop;
    const sx = official ? (x / width) * img.naturalWidth : 0;
    const sy = official ? (y / height) * img.naturalHeight : 0;
    const sw = official ? (w / width) * img.naturalWidth : img.naturalWidth;
    const sh = official ? (h / height) * img.naturalHeight : img.naturalHeight;
    for (const limit of [392, 240, 144, 96]) {
        const scale = Math.min(1, limit / sw, Math.round(limit * 0.5) / sh);
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(sw * scale));
        canvas.height = Math.max(1, Math.round(sh * scale));
        const context = canvas.getContext('2d')!;
        context.drawImage(
            img,
            sx,
            sy,
            sw,
            sh,
            0,
            0,
            canvas.width,
            canvas.height,
        );
        if (official && compactWord) {
            // Remove transparent space below the art, not any logo pixels.
            // Keep one clear row so Word places the text close without overlap.
            const pixels = context.getImageData(
                0,
                0,
                canvas.width,
                canvas.height,
            );
            const stride = canvas.width * 4;
            let bottom = canvas.height;
            while (bottom > 1) {
                let alpha = (bottom - 1) * stride + 3;
                while (alpha < bottom * stride && pixels.data[alpha] === 0)
                    alpha += 4;
                if (alpha < bottom * stride) break;
                bottom -= 1;
            }
            if (bottom + 1 < canvas.height) {
                canvas.height = bottom + 1;
                context.putImageData(pixels, 0, 0);
            }
        }
        const data = canvas.toDataURL('image/png');
        if (data.length <= 32000) return data;
    }
    throw Error('Image too large');
}

export function emailDraft(formatter: Formatter, d: Draft, png: string) {
    const b = d.brand;
    const official = usesOfficialLockup(b);
    const logoWidth = 192;
    const badge = png
        ? `<img ${official ? 'width="' + logoWidth + '"' : 'height="42"'} src="cid:studio-logo@elcomware.example" alt="${official ? 'Elcomware' : ''}" style="vertical-align:middle"> `
        : '';
    const organisation =
        official && png ? separateOrganisationName(b) : b.organisation;
    const identity = organisation
        ? '<strong>' + xml(organisation) + '</strong>'
        : '';
    const tagline =
        official && b.tagline
            ? `<div style="margin-left:${png ? Math.round(logoWidth * officialWordmarkOffset) : 0}px;white-space:nowrap;font:600 9px/1.3 Arial,sans-serif">${xml(b.tagline)}</div>`
            : '';
    const rows = bodyHTML(d.body, 'email');
    const band = b.layout === 'Band';
    const html = `<!doctype html><html><body><div style="max-width:660px;color:${b.ink};font:16px/1.6 ${b.typeface},sans-serif"><div style="padding:12px;border-bottom:3px solid ${b.accent};${band ? 'background:' + b.ink + ';color:white' : ''}">${badge}${identity}${tagline}</div><p style="font-size:13px">${xml(d.reference)} &nbsp; ${xml(dateLabel(formatter, d.date))}</p>${rows}<p>${xml(d.closing)}<br><strong>${xml(d.signer)}</strong><br>${xml(d.role)}</p><div style="border-top:1px solid ${b.accent};padding-top:12px;font-size:13px">${[b.address, b.contact, b.footer].map(xml).join('<br>')}</div></div></body></html>`;
    const outer = 'rel_' + crypto.randomUUID(),
        alt = 'alt_' + crypto.randomUUID();
    const lines = [
        'X-Unsent: 1',
        'MIME-Version: 1.0',
        'Date: ' + new Date().toUTCString(),
    ];
    if (/^[\w.%+-]+@[\w.-]+\.[a-zA-Z]{2,}$/.test(d.email))
        lines.push('To: ' + d.email);
    const chunks: string[] = [];
    for (const c of d.title.replace(/[\r\n]+/g, ' ')) {
        if (
            !chunks.length ||
            encoder.encode(chunks[chunks.length - 1] + c).length > 42
        )
            chunks.push(c);
        else chunks[chunks.length - 1] += c;
    }
    lines.push(
        'Subject: ' +
            chunks.map((c) => '=?UTF-8?B?' + encoded(c) + '?=').join('\r\n '),
        'Content-Type: multipart/related; boundary="' + outer + '"',
        '',
        '--' + outer,
        'Content-Type: multipart/alternative; boundary="' + alt + '"',
        '',
    );
    for (const [type, text] of [
        ['plain', plainText(formatter, d)],
        ['html', html],
    ])
        lines.push(
            '--' + alt,
            'Content-Type: text/' + type + '; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            '',
            wrapBase64(encoded(text)),
        );
    lines.push('--' + alt + '--');
    if (png)
        lines.push(
            '--' + outer,
            'Content-Type: image/png',
            'Content-ID: <studio-logo@elcomware.example>',
            'Content-Disposition: inline; filename="logo.png"',
            'Content-Transfer-Encoding: base64',
            '',
            wrapBase64(png.split(',')[1]),
        );
    lines.push('--' + outer + '--', '');
    return lines.join('\r\n');
}

function packageFiles(entries: Record<string, string | Uint8Array>) {
    const body: Uint8Array[] = [],
        dir: Uint8Array[] = [];
    let offset = 0;
    function packet(...fields: [number, number][]) {
        const bytes = new Uint8Array(fields.reduce((n, [size]) => n + size, 0));
        const view = new DataView(bytes.buffer);
        let i = 0;
        for (const [size, value] of fields) {
            if (size === 2) view.setUint16(i, value, true);
            else view.setUint32(i, value, true);
            i += size;
        }
        return bytes;
    }
    for (const [file, data] of Object.entries(entries)) {
        const name = encoder.encode(file);
        const bytes = typeof data === 'string' ? encoder.encode(data) : data;
        let crc = 0xffffffff;
        for (const byte of bytes) {
            crc ^= byte;
            for (let i = 0; i < 8; i++)
                crc = crc & 1 ? (crc >>> 1) ^ 0xedb88320 : crc >>> 1;
        }
        const common = packet(
            [2, 20],
            [2, 0],
            [2, 0],
            [2, 0],
            [2, 33],
            [4, ~crc],
            [4, bytes.length],
            [4, bytes.length],
            [2, name.length],
            [2, 0],
        );
        body.push(packet([4, 0x04034b50]), common, name, bytes);
        dir.push(
            packet([4, 0x02014b50], [2, 20]),
            common,
            packet([2, 0], [2, 0], [2, 0], [4, 0], [4, offset]),
            name,
        );
        offset += 4 + common.length + name.length + bytes.length;
    }
    const count = Object.keys(entries).length;
    const end = packet(
        [4, 0x06054b50],
        [2, 0],
        [2, 0],
        [2, count],
        [2, count],
        [4, dir.reduce((n, b) => n + b.length, 0)],
        [4, offset],
        [2, 0],
    );
    return new Blob(
        [...body, ...dir, end].map((a) => a.slice().buffer),
        {
            type: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        },
    );
}

export function wordFile(
    formatter: Formatter,
    d: Draft,
    png: string,
    formatName: string,
) {
    const b = d.brand,
        ink = b.ink.slice(1),
        accent = b.accent.slice(1);
    const ns = 'http://schemas.openxmlformats.org';
    const rel = ns + '/officeDocument/2006/relationships';
    const root = (name: string, body: string, attrs: string) =>
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><' +
        name +
        ' ' +
        attrs +
        '>' +
        body +
        '</' +
        name +
        '>';
    const relationships = (type: string, target: string) =>
        root(
            'Relationships',
            '<Relationship Id="rId1" Type="' +
                rel +
                '/' +
                type +
                '" Target="' +
                target +
                '"/>',
            'xmlns="' + ns + '/package/2006/relationships"',
        );
    const official = usesOfficialLockup(b);
    const footer = b.footer.trim() !== '';
    let picture = '';
    let pictureOffset = 0;
    const files: Record<string, string | Uint8Array> = {
        '[Content_Types].xml': root(
            'Types',
            '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="png" ContentType="image/png"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>' +
                (footer
                    ? '<Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/>'
                    : ''),
            'xmlns="' + ns + '/package/2006/content-types"',
        ),
        '_rels/.rels': relationships('officeDocument', 'word/document.xml'),
    };
    if (png) {
        const bytes = Uint8Array.from(atob(png.split(',')[1]), (c) =>
            c.charCodeAt(0),
        );
        const dv = new DataView(bytes.buffer);
        const aspect = dv.getUint32(16) / dv.getUint32(20);
        const width = Math.round(Math.min(1490000, 450000 * aspect)),
            height = Math.round(width / aspect);
        pictureOffset = Math.round((width / 635) * officialWordmarkOffset);
        const dim = 'cx="' + width + '" cy="' + height + '"';
        files['word/_rels/document.xml.rels'] = relationships(
            'image',
            'media/logo.png',
        );
        files['word/media/logo.png'] = bytes;
        picture = `<w:r><w:drawing><wp:inline${official ? ' distT="0" distB="0" distL="0" distR="0"' : ''}><wp:extent ${dim}/><wp:docPr id="1" name="Logo"${official ? ' descr="Elcomware"' : ''}/><a:graphic><a:graphicData uri="${ns}/drawingml/2006/picture"><pic:pic><pic:nvPicPr><pic:cNvPr id="2" name="logo.png"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip r:embed="rId1"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext ${dim}/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>`;
    }
    const para = (
        text: string,
        size = 22,
        bold = false,
        extra = '',
        pre = '',
        color = ink,
        after = 105,
    ) =>
        `<w:p><w:pPr>${bold ? '<w:keepNext/>' : ''}${extra}<w:spacing w:after="${after}" w:line="298" w:lineRule="auto"/></w:pPr>${pre}<w:r><w:rPr><w:rFonts w:ascii="${b.typeface}" w:hAnsi="${b.typeface}"/>${bold ? '<w:b/>' : ''}<w:color w:val="${color}"/><w:sz w:val="${size}"/></w:rPr><w:t xml:space="preserve">${xml(text).replace(/\r?\n/g, '</w:t><w:br/><w:t xml:space="preserve">')}</w:t></w:r></w:p>`;
    const links: string[] = [];
    const run = (r: Inline, l: Line) => {
        const size =
            l.kind === 'heading' ? 27 : l.kind === 'subheading' ? 24 : 22;
        const flags = [
            r.b || size > 22 ? '<w:b/>' : '',
            r.i || l.kind === 'quote' ? '<w:i/>' : '',
            r.s ? '<w:strike/>' : '',
            '<w:color w:val="' + (r.href ? '23598C' : ink) + '"/>',
            '<w:sz w:val="' + size + '"/>',
            r.mark ? '<w:highlight w:val="yellow"/>' : '',
            r.u || r.href ? '<w:u w:val="single"/>' : '',
        ].join('');
        const text = `<w:r><w:rPr><w:rFonts w:ascii="${b.typeface}" w:hAnsi="${b.typeface}"/>${flags}</w:rPr><w:t xml:space="preserve">${xml(r.text)}</w:t></w:r>`;
        if (!r.href) return text;
        const id = 'link' + links.length;
        links.push(
            '<Relationship Id="' +
                id +
                '" Type="' +
                rel +
                '/hyperlink" Target="' +
                xml(r.href) +
                '" TargetMode="External"/>',
        );
        return '<w:hyperlink r:id="' + id + '">' + text + '</w:hyperlink>';
    };
    const paragraph = (l: Line) => {
        if (l.kind === 'page')
            return '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
        const heading = l.kind === 'heading' || l.kind === 'subheading';
        const bullet =
            l.kind === 'item'
                ? '•  '
                : l.kind === 'number'
                  ? l.index + '.  '
                  : '';
        const indent = bullet
            ? '<w:ind w:left="460" w:hanging="300"/>'
            : l.kind === 'quote'
              ? '<w:ind w:left="460" w:right="460"/>'
              : '';
        const align = l.align === 'justify' ? 'both' : l.align;
        const level = heading
            ? '<w:outlineLvl w:val="' + (l.kind === 'heading' ? 0 : 1) + '"/>'
            : '';
        return (
            '<w:p><w:pPr>' +
            (heading ? '<w:keepNext/>' : '') +
            '<w:spacing w:after="105" w:line="298" w:lineRule="auto"/>' +
            indent +
            '<w:jc w:val="' +
            align +
            '"/>' +
            level +
            '</w:pPr>' +
            (bullet ? run({ text: bullet }, l) : '') +
            l.runs.map((r) => run(r, l)).join('') +
            '</w:p>'
        );
    };
    const rule = (side: string) =>
        `<w:pBdr><w:${side} w:val="single" w:sz="12" w:space="6" w:color="${accent}"/></w:pBdr>`;
    const band = b.layout === 'Band';
    const organisation =
        official && picture ? separateOrganisationName(b) : b.organisation;
    const headerShading = band ? '<w:shd w:fill="' + ink + '"/>' : '';
    const headerColour = band ? 'FFFFFF' : ink;
    const officialTagline = official ? b.tagline : '';
    // These are two lines of one Word paragraph, not separate blocks with
    // independent automatic line and paragraph spacing.
    const header = officialTagline
        ? `<w:p><w:pPr>${rule('bottom')}${headerShading}${pictureOffset ? '<w:tabs><w:tab w:val="left" w:pos="' + pictureOffset + '"/></w:tabs>' : ''}<w:spacing w:after="105" w:line="240" w:lineRule="auto"/></w:pPr>${picture}${
              organisation
                  ? `<w:r><w:rPr><w:rFonts w:ascii="${b.typeface}" w:hAnsi="${b.typeface}"/><w:b/><w:color w:val="${headerColour}"/><w:sz w:val="28"/></w:rPr><w:t xml:space="preserve">${picture ? '   ' : ''}${xml(organisation)}</w:t></w:r>`
                  : ''
          }<w:r><w:rPr><w:sz w:val="16"/></w:rPr><w:br/></w:r><w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial"/><w:b/><w:color w:val="${headerColour}"/><w:w w:val="72"/><w:sz w:val="16"/></w:rPr>${pictureOffset ? '<w:tab/>' : ''}<w:t>${xml(officialTagline)}</w:t></w:r></w:p>`
        : para(
              (picture && organisation ? '   ' : '') + organisation,
              28,
              true,
              rule('bottom') + headerShading,
              picture,
              headerColour,
          );
    files['word/document.xml'] = root(
        'w:document',
        '<w:body>' +
            [
                header,
                para(
                    [b.address, b.contact].filter(Boolean).join('   ·   '),
                    18,
                ),
                para(
                    [formatName, d.reference, dateLabel(formatter, d.date)]
                        .filter(Boolean)
                        .join('   /   '),
                    19,
                ),
                d.recipient ? para(d.recipient) : '',
                para(d.title, b.layout === 'Editorial' ? 46 : 35, true),
                ...blocks(d.body).map(paragraph),
                para(d.closing),
                para(d.signer, 22, true),
                para(d.role, 20),
                '<w:sectPr>' +
                    (footer
                        ? '<w:footerReference w:type="default" r:id="rIdFooter"/>'
                        : '') +
                    '<w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1240" w:right="1180" w:bottom="1240" w:left="1180" w:header="600" w:footer="600" w:gutter="0"/></w:sectPr>',
            ].join('') +
            '</w:body>',
        `xmlns:w="${ns}/wordprocessingml/2006/main" xmlns:r="${rel}" xmlns:wp="${ns}/drawingml/2006/wordprocessingDrawing" xmlns:a="${ns}/drawingml/2006/main" xmlns:pic="${ns}/drawingml/2006/picture"`,
    );
    if (footer) {
        files['word/footer1.xml'] = root(
            'w:ftr',
            para(b.footer, 18, false, rule('top'), '', ink, 0),
            `xmlns:w="${ns}/wordprocessingml/2006/main"`,
        );
        links.push(
            `<Relationship Id="rIdFooter" Type="${rel}/footer" Target="footer1.xml"/>`,
        );
    }
    if (links.length) {
        const name = 'word/_rels/document.xml.rels';
        const existing =
            files[name] ||
            root(
                'Relationships',
                '',
                'xmlns="' + ns + '/package/2006/relationships"',
            );
        files[name] = String(existing).replace(
            '</Relationships>',
            links.join('') + '</Relationships>',
        );
    }
    return packageFiles(files);
}

export async function exportDraft(
    formatter: Formatter,
    d: Draft,
    ext: 'docx' | 'eml',
    formatName: string,
) {
    const png = await rasterLogo(
        markURL(d.brand, d.brand.layout === 'Band'),
        ext === 'docx',
        usesOfficialLockup(d.brand),
    );
    const blob =
        ext === 'docx'
            ? wordFile(formatter, d, png, formatName)
            : new Blob([emailDraft(formatter, d, png)], {
                  type: 'message/rfc822',
              });
    downloadDraft(d.title, ext, blob);
}
