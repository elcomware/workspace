import { publicFormats } from './localeConfig';
import { money } from './model';
import type { PublicEntry } from './model';
import type { Content } from './model';
import { attachDiscovery } from './discoveryBrief';

type Offer = PublicEntry & { published: Content };

async function currentOffers() {
    try {
        const response = await fetch('/api/public', {
            cache: 'no-store',
            signal: AbortSignal.timeout(5000),
        });
        if (!response.ok) throw Error();
        const { entries } = (await response.json()) as {
            entries: PublicEntry[];
        };
        return entries.filter(
            (item): item is Offer => item.kind === 'offer' && !!item.published,
        );
    } catch {
        // An offline visitor can still use the personalised plan without an estimate.
        return [];
    }
}

function mount(root: HTMLElement) {
    const get = <T extends HTMLElement = HTMLElement>(selector: string) =>
        root.querySelector<T>(selector)!;
    const lang = root.dataset.lang === 'fr' ? 'fr' : 'en';
    const form = get<HTMLFormElement>('#discovery-form');
    const plan = get('#discovery-plan');
    const next = get<HTMLButtonElement>('button[type=submit]');
    const back = get('[data-back]');
    const notice = get('#discovery-error');
    const questions = Array.from(form.querySelectorAll('fieldset'));
    const steps = Array.from(
        root.querySelectorAll<HTMLButtonElement>('[data-step-link]'),
    );
    const panel = get<HTMLDetailsElement>('.proposal');
    const offers = get('#discovery-offers');
    const transferError = get('[data-storage-message]');
    const declined = new Set<string>();
    const review = get<HTMLButtonElement>('[data-review]');
    let furthest = 0;
    let index = 0;
    let recommended: Offer[] = [];
    let summary = '';

    function show(target: number) {
        index = target;
        furthest = Math.max(target, furthest);
        const position = Math.min(target + 1, questions.length);
        get('[data-position]').textContent = String(position);
        get<HTMLProgressElement>('progress').value = position;
        const audience = form.querySelector<HTMLInputElement>(
            '[name=audience]:checked',
        )?.value;
        for (const example of form.querySelectorAll<HTMLElement>(
            '[data-example]',
        )) {
            example.hidden = example.dataset.example !== audience;
        }
        const finished = target === questions.length;
        form.hidden = finished;
        plan.hidden = !finished;
        notice.hidden = true;
        transferError.hidden = true;
        back.hidden = target === 0;
        const last = target === questions.length - 1;
        review.hidden = last || furthest < questions.length;
        get('[data-next]').hidden = last;
        get('[data-finish]').hidden = !last;
        questions.forEach((item, i) => {
            item.hidden = i !== target;
            const parent = steps[i].parentElement!;
            steps[i].disabled = i > furthest || i === target;
            parent.classList.toggle(
                'complete',
                !!item.querySelector('input:checked'),
            );
            if (i === target) parent.setAttribute('aria-current', 'step');
            else parent.removeAttribute('aria-current');
        });
        const heading = get(
            finished ? '#plan-title' : 'fieldset:not([hidden]) legend',
        );
        heading.focus({ preventScroll: true });
        root.scrollIntoView({ block: 'start' });
    }

    function selectedOffers() {
        if (!panel.open) return [];
        return recommended.filter(
            (_, i) => offers.querySelectorAll('input')[i].checked,
        );
    }

    function total() {
        const selected = selectedOffers();
        const amount = selected.reduce(
            (sum, offer) => sum + offer.published.price,
            0,
        );
        const include = selected.length > 0;
        get('.total').hidden = !include;
        get('[data-plan-alone]').hidden = include;
        get('[data-together]').hidden = !include;
        const price = get('[data-total]');
        if (include) {
            price.dataset.money = String(amount);
            price.textContent = money(amount, lang);
        } else {
            delete price.dataset.money;
            price.textContent = '';
        }
    }

    function renderPlan() {
        panel.open = false;
        const answers = Array.from(
            form.querySelectorAll<HTMLInputElement>('input:checked'),
        );
        const organisation = get<HTMLInputElement>(
            '[name=organisation]',
        ).value.trim();
        const statement =
            get<HTMLTextAreaElement>('[name=statement]').value.trim();
        get('.plan-summary').textContent = organisation;
        get('.plan-summary').hidden = !organisation;
        get('.draft p').textContent = statement;
        get('.draft').hidden = !statement;
        const date = get<HTMLTimeElement>('[data-report-date]');
        date.dateTime = date.dataset.date = new Date().toISOString();
        date.textContent = publicFormats(lang).date(date.dateTime);

        // Resolve conflicting descriptions before testing a new visual identity.
        const first =
            answers.find((answer) => answer.value === 'no') || answers[0];
        for (const action of plan.querySelectorAll<HTMLElement>(
            '[data-start]',
        )) {
            action.hidden = action.dataset.start !== first.value;
        }
        const ordered = [
            first,
            ...answers.filter((answer) => answer !== first),
        ];
        const lines = [
            get('#plan-title').textContent!.trim(),
            organisation,
            statement,
            get('[data-start]:not([hidden])').textContent!.trim(),
        ];
        get('[data-advice-list]').replaceChildren(
            ...ordered.map((answer) => {
                const item = document.createElement('li');
                const label = document.createElement('strong');
                label.textContent = answer
                    .parentElement!.querySelector('span')!
                    .textContent!.trim();
                const advice = get(
                    '#advice-' + answer.value,
                ).textContent!.trim();
                item.append(label, advice);
                lines.push(label.textContent + ' — ' + advice);
                return item;
            }),
        );
        summary = lines.filter(Boolean).join('\n');
        get('[data-letterhead]').hidden = !answers.some(
            (answer) => answer.value === 'letters',
        );
    }

    // Show advice immediately, even offline. Request the catalogue only when
    // a visitor asks for an estimate. Ignore stale requests after answer edits.
    let sequence = 0;
    panel.addEventListener('toggle', async () => {
        const current = ++sequence;
        recommended = [];
        offers.replaceChildren();
        get('[data-quote-body]').hidden = true;
        get('[data-pending]').hidden = !panel.open;
        total();
        if (!panel.open) return;
        const catalogue = await currentOffers();
        if (current !== sequence || !panel.open) return;
        get('[data-pending]').hidden = true;
        get('[data-quote-body]').hidden = false;
        const answers = Array.from(
            form.querySelectorAll<HTMLInputElement>('input:checked'),
        );
        // One visual identity package covers both templates and a visual system.
        // Recommend only published offers and never charge twice for the same package.
        const ids = new Set(
            answers.flatMap((input) =>
                input.dataset.offer ? [input.dataset.offer] : [],
            ),
        );
        recommended = catalogue.filter((entry) => ids.has(entry.id));
        get('[data-unavailable]').hidden = recommended.length === ids.size;
        get('[data-estimate-note]').hidden = !recommended.length;
        for (const { id, published } of recommended) {
            const label = document.createElement('label');
            const option = document.createElement('input');
            option.type = 'checkbox';
            option.value = id;
            option.checked = !declined.has(id);
            const copy = document.createElement('span');
            const title = document.createElement('strong');
            const detail = document.createElement('small');
            title.textContent = published[lang].title;
            title.id = 'plan-title-' + id;
            detail.textContent = published[lang].summary;
            copy.append(title, detail);
            const price = document.createElement('bdi');
            price.dataset.money = String(published.price);
            price.textContent = money(published.price, lang);
            label.append(option, copy, price);
            offers.append(label);
            if (published.service !== 'unsure') {
                const details = document.createElement('a');
                details.textContent = get('[data-offer-link]').textContent;
                details.href =
                    '/' + lang + '/services/' + published.service + '/#' + id;
                details.target = '_blank';
                details.rel = 'noopener';
                details.setAttribute('aria-describedby', title.id);
                offers.append(details);
            }
        }
        total();
    });

    next.disabled = false;
    steps.forEach((step, i) => step.addEventListener('click', () => show(i)));
    back.addEventListener('click', () => show(index - 1));
    form.addEventListener('change', () => {
        notice.hidden = true;
    });
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        advance(false);
    });
    review.addEventListener('click', () => advance(true));
    function advance(reviewing: boolean) {
        if (next.disabled || form.hidden) return;
        const finish = reviewing || index === questions.length - 1;
        const missing = questions.findIndex(
            (step, i) =>
                (finish || i === index) && !step.querySelector('input:checked'),
        );
        if (missing !== -1) {
            if (index !== missing) show(missing);
            notice.hidden = false;
            questions[missing].querySelector('input')!.focus();
            return;
        }
        if (!finish) {
            show(index + 1);
            return;
        }
        renderPlan();
        show(questions.length);
    }
    offers.addEventListener('change', (event) => {
        const option = event.target;
        if (!(option instanceof HTMLInputElement)) return;
        if (option.checked) declined.delete(option.value);
        else declined.add(option.value);
        total();
    });
    get('[data-print]').addEventListener('click', () => window.print());
    get('[data-revise]').addEventListener('click', () => show(0));
    get('[data-restart]').addEventListener('click', () => {
        form.reset();
        furthest = 0;
        summary = '';
        declined.clear();
        get('.plan-summary').textContent = '';
        get('.draft p').textContent = '';
        show(0);
    });

    get('[data-brief-start]').addEventListener('click', () => {
        const url = new URL('/' + lang + '/contact/', location.origin);
        const locale = new URLSearchParams(location.search).get('locale');
        if (locale) url.searchParams.set('locale', locale);
        const selection = selectedOffers();
        const phases = new Set(
            selection.map((offer) => offer.published.service),
        );
        const phase =
            phases.size === 1
                ? selection[0].published.service
                : selection.length
                  ? 'unsure'
                  : 'identity';
        url.searchParams.set('service', phase);
        url.searchParams.set(
            'goal',
            get<HTMLInputElement>('[name=goal]:checked').value,
        );
        if (selection.length)
            url.searchParams.set(
                'offers',
                selection.map((entry) => entry.id).join(','),
            );
        if (transferError.hidden && !attachDiscovery(url, summary)) {
            transferError.hidden = false;
            return;
        }
        location.assign(url);
    });

    get('[data-plan-download]').addEventListener('click', () => {
        const content: string[] = [
            'Elcomware · ' + get('[data-report-date]').textContent,
            summary,
        ];
        const selected = panel.open
            ? offers.querySelectorAll('label:has(:checked)')
            : [];
        if (selected.length) {
            content.push(get('.proposal h3').textContent!);
            for (const row of selected) {
                content.push(
                    row.querySelector('strong')!.textContent +
                        ' · ' +
                        row.querySelector('bdi')!.textContent,
                );
                content.push(row.querySelector('small')!.textContent!);
            }
            content.push(
                Array.from(get('.total').children)
                    .map((item) => item.textContent)
                    .join(' · '),
            );
            content.push(get('[data-estimate-note]').textContent!);
        }
        if (
            panel.open &&
            !get('[data-quote-body]').hidden &&
            !get('[data-unavailable]').hidden
        )
            content.push(get('[data-unavailable]').textContent!);
        const link = document.createElement('a');
        const url = URL.createObjectURL(
            new Blob(['\uFEFF' + content.join('\n\n')], {
                type: 'text/plain;charset=utf-8',
            }),
        );
        link.href = url;
        link.download =
            'elcomware-' +
            (lang === 'fr' ? 'plan-identite' : 'identity-plan') +
            '.txt';
        plan.append(link);
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 2000);
    });
}

const root = document.querySelector<HTMLElement>('[data-discover]');
if (root) mount(root);
