// The designer has no storage or upload endpoint. Copy user input as text only.
import { downloadRoute } from '@/lib/media-slots';
const form = document.querySelector<HTMLFormElement>('#lh-form')!;
const paper = document.querySelector<HTMLElement>('.lh-paper')!;
const colour = form.querySelector<HTMLInputElement>('#lh-colour')!;
const file = form.querySelector<HTMLInputElement>('#lh-logo')!;
const fileError = form.querySelector<HTMLElement>('#lh-file-error')!;
const remove = form.querySelector<HTMLButtonElement>('#lh-remove')!;
const logo = paper.querySelector<HTMLImageElement>('#lh-mark')!;
const print = document.querySelector<HTMLButtonElement>('#lh-print')!;
const message = form.querySelector<HTMLTextAreaElement>('textarea')!;
const space = paper.querySelector<HTMLElement>('.lh-body')!;
const warning = form.querySelector<HTMLElement>('#lh-fit')!;
const template = document.querySelector<HTMLAnchorElement>('#lh-download')!;

function localTemplate() {
    if (document.documentElement.lang.startsWith('ar'))
        template.href = downloadRoute('letterhead', 'ar');
}
localTemplate();
new MutationObserver(localTemplate).observe(document.documentElement, {
    attributes: true,
    attributeFilter: ['lang'],
});

function checkLength() {
    if (!space.clientHeight) return;
    const fits = space.scrollHeight <= space.clientHeight + 1;
    warning.hidden = fits;
    message.setCustomValidity(fits ? '' : warning.textContent!.trim());
}
function preview() {
    const theme = form.querySelector<HTMLInputElement>(
        'input[name=layout]:checked',
    )!;
    paper.dataset.style = theme.value;
    paper.style.setProperty('--tone', colour.value);
    for (const input of form.querySelectorAll<
        HTMLInputElement | HTMLTextAreaElement
    >('[data-field]')) {
        const copy = paper.querySelector<HTMLElement>(
            '[data-copy=' + input.dataset.field + ']',
        )!;
        copy.textContent = input.value.trim();
    }
    checkLength();
}
form.addEventListener('input', (event) => {
    const input = event.target;
    if (input instanceof HTMLInputElement && input.dataset.tone)
        colour.value = input.dataset.tone;
    preview();
});
new ResizeObserver(checkLength).observe(space);
preview();
print.disabled = false;
form.addEventListener('submit', (event) => {
    event.preventDefault();
    preview();
    if (form.reportValidity() && !print.disabled) window.print();
});

let activeLogo = '';
let revision = 0;
function clearLogo() {
    if (activeLogo) URL.revokeObjectURL(activeLogo);
    activeLogo = '';
    logo.removeAttribute('src');
    logo.hidden = remove.hidden = true;
}
remove.addEventListener('click', () => {
    revision++;
    clearLogo();
    file.value = '';
    fileError.hidden = true;
    print.disabled = false;
    file.focus();
});

async function validImage(image: File) {
    if (image.size > 2 * 1024 * 1024) return false;
    const header = new Uint8Array(await image.slice(0, 12).arrayBuffer());
    const signature = String.fromCharCode(...header);
    return (
        (image.type === 'image/png' &&
            signature.startsWith('\x89PNG\r\n\x1a\n')) ||
        (image.type === 'image/jpeg' && signature.startsWith('\xff\xd8\xff')) ||
        (image.type === 'image/webp' &&
            signature.startsWith('RIFF') &&
            signature.endsWith('WEBP'))
    );
}

file.addEventListener('change', async () => {
    const image = file.files?.[0];
    if (!image) return;
    const ticket = ++revision;
    print.disabled = true;
    fileError.hidden = true;
    let pending = '';
    try {
        if (!(await validImage(image))) throw new Error('Unsupported logo');
        const probe = new Image();
        pending = probe.src = URL.createObjectURL(image);
        await probe.decode();
        if (ticket !== revision) return;
        clearLogo();
        logo.src = activeLogo = pending;
        pending = '';
        logo.hidden = remove.hidden = false;
    } catch {
        if (ticket === revision) {
            file.value = '';
            fileError.hidden = false;
        }
    } finally {
        if (pending) URL.revokeObjectURL(pending);
        if (ticket === revision) print.disabled = false;
    }
});
