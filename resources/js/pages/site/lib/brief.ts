import { briefAttribution } from './briefAttribution';
import { submissionHeaders } from './submission';
import { takeDiscovery } from './discoveryBrief';
import { plannerEstimate, startingPrice } from './planner-estimate';
const form = document.querySelector<HTMLFormElement>('#brief-form');
if (form) {
    type Field = HTMLSelectElement | HTMLInputElement | HTMLTextAreaElement;
    const pick = <T extends HTMLElement>(selector: string) =>
        form.querySelector<T>(selector)!;
    const fields = Array.from(form.querySelectorAll<Field>('[name]'));
    const params = new URLSearchParams(location.search);
    for (const id of ['service', 'goal']) {
        const field = pick<HTMLSelectElement>('#' + id);
        const value = params.get(id);
        if (
            value &&
            Array.from(field.options).some((option) => option.value === value)
        )
            field.value = value;
    }
    const contact = pick<HTMLInputElement>('#contact-detail');
    const channel = pick<HTMLSelectElement>('#preferred');
    const result = pick('#brief-result');
    const submit = pick<HTMLButtonElement>('#brief-submit');
    const copy = form.dataset;
    const contactLabel = pick('label[for="contact-detail"] span');
    const meter = pick<HTMLProgressElement>('#completion');
    const required = fields.filter((field) => field.required);
    meter.max = required.length;
    function updateProgress() {
        meter.value = required.filter((field) => {
            if (!field.value.trim() || !field.validity.valid) return false;
            if (field !== contact) return true;
            return validContact(field.value.trim());
        }).length;
        pick('#completed-count').textContent = meter.value + ' / ' + meter.max;
    }
    // Keep the visitor's original input on screen. The CRM accepts international
    // numbers with ASCII digits, including those entered on Arabic keyboards.
    const contactValue = (value: string) =>
        contact.type === 'tel'
            ? value.replace(/[٠-٩۰-۹]/g, (digit) =>
                  String(digit.charCodeAt(0) & 15),
              )
            : value;
    function validContact(raw: string) {
        const value = contactValue(raw);
        return contact.type === 'email'
            ? contact.validity.valid && /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(value)
            : /^\+?[\d\s().-]+$/.test(value) &&
                  /^\d{7,15}$/.test(value.replace(/\D/g, ''));
    }
    function updateContact() {
        const email = channel.value === 'email';
        const next = email ? 'email' : 'tel';
        if (contact.type !== next) contact.value = '';
        contact.type = next;
        contact.placeholder = email ? 'alex@example.org' : '+228 …';
        contactLabel.textContent = email ? copy.email! : copy.telephone!;
        contact.removeAttribute('aria-invalid');
        pick('#contact-detail-error').textContent = '';
        updateProgress();
    }
    function validate(field: Field) {
        const value = field.value.trim();
        let message = '';
        if (field.required && !value) {
            message =
                field instanceof HTMLSelectElement
                    ? copy.select!
                    : copy.required!;
        } else if (field === contact && !validContact(value)) {
            message =
                contact.type === 'email'
                    ? copy.invalidEmail!
                    : copy.invalidPhone!;
        }
        field.setAttribute('aria-invalid', String(Boolean(message)));
        pick('#' + field.id + '-error').textContent = message;
        return !message;
    }
    let requestId = crypto.randomUUID();
    let lastPayload = '';
    const requested = [
        ...new Set(params.get('offers')?.split(',').filter(Boolean) ?? []),
    ];
    type Offer = {
        id: string;
        kind: string;
        published: {
            price: number;
            service: string;
            en: { title: string };
            fr: { title: string };
        };
    };
    let chosen: Offer[] = [];
    const list = pick('#brief-items');
    const selection = pick('.requested-items');
    const service = pick<HTMLSelectElement>('#service');
    const field = pick<HTMLTextAreaElement>('#objective');
    const discovery = takeDiscovery();
    if (discovery) {
        field.value = discovery;
        field.rows = 6;
        // Offer selection and locale formatting must not overwrite the personalised scope.
        field.dataset.touched = 'true';
        document.querySelector<HTMLElement>('.brief-discovery')!.hidden = true;
    }
    function showSelection() {
        selection.hidden = !chosen.length;
        const lang = copy.lang === 'fr' ? 'fr' : 'en';
        list.replaceChildren();
        for (const item of chosen) {
            const row = document.createElement('div');
            const name = document.createElement('span');
            name.textContent = item.published[lang].title;
            const price = document.createElement('span');
            price.className = 'line-price';
            const amount = startingPrice(item.published.price);
            if (amount === null) {
                price.textContent =
                    lang === 'fr' ? 'Sur devis' : 'Quote needed';
            } else {
                price.dataset.money = String(amount);
                price.textContent = amount.toLocaleString('fr-FR') + ' FCFA';
            }
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.textContent = lang === 'en' ? 'Remove' : 'Retirer';
            remove.addEventListener('click', () => {
                const index = chosen.indexOf(item);
                chosen = chosen.filter((entry) => entry.id !== item.id);
                const url = new URL(location.href);
                if (chosen.length) {
                    const phases = new Set(
                        chosen.map((entry) => entry.published.service),
                    );
                    service.value =
                        phases.size === 1
                            ? chosen[0].published.service
                            : 'unsure';
                    url.searchParams.set(
                        'offers',
                        chosen.map((x) => x.id).join(','),
                    );
                    url.searchParams.set('service', service.value);
                } else url.searchParams.delete('offers');
                if (url.searchParams.get('from_offer') === item.id) {
                    url.searchParams.delete('from_offer');
                    url.searchParams.delete('from_offer_lang');
                }
                history.replaceState(null, '', url);
                clearResult();
                showSelection();
                (
                    list.querySelectorAll('button')[
                        Math.min(index, chosen.length - 1)
                    ] ?? service
                ).focus();
            });
            row.append(name, price, remove);
            list.append(row);
        }
        const titles = chosen.map((item) => item.published[lang].title);
        if (!field.dataset.touched) {
            if (chosen.length)
                field.dataset.offers = JSON.stringify({ prefix: '', titles });
            else delete field.dataset.offers;
            field.value = titles.length ? titles.join(' + ') + '. ' : '';
        }
        const total = plannerEstimate(
            chosen.map((item) => item.published.price),
        );
        const totalLabel = pick('#offer-total');
        if (total === null) {
            delete totalLabel.dataset.money;
            totalLabel.textContent =
                lang === 'fr' ? 'Sur devis' : 'Quote needed';
        } else {
            totalLabel.dataset.money = String(total);
            totalLabel.textContent = total.toLocaleString('fr-FR') + ' FCFA';
        }
        window.dispatchEvent(new CustomEvent('ew:offers'));
        updateProgress();
    }
    const unavailable = pick('.offer-unavailable');
    const retryOffers = pick<HTMLButtonElement>('#retry-offers');
    const skipOffers = pick<HTMLButtonElement>('#skip-offers');
    async function loadOffers() {
        submit.disabled = retryOffers.disabled = skipOffers.disabled = true;
        try {
            const response = await fetch('/api/public', {
                signal: AbortSignal.timeout(12000),
            });
            if (!response.ok) throw Error();
            const { entries }: { entries: Offer[] } = await response.json();
            const found = entries.filter(
                (item) => item.kind === 'offer' && requested.includes(item.id),
            );
            if (found.length !== requested.length) throw Error();
            chosen = found;
            showSelection();
            unavailable.hidden = true;
            submit.disabled = false;
        } catch {
            unavailable.hidden = false;
        } finally {
            retryOffers.disabled = skipOffers.disabled = false;
        }
    }
    if (requested.length) {
        void loadOffers();
        retryOffers.addEventListener('click', async () => {
            await loadOffers();
            if (unavailable.hidden) pick('summary#estimate-label').focus();
            else retryOffers.focus();
        });
        skipOffers.addEventListener('click', () => {
            const url = new URL(location.href);
            url.searchParams.delete('offers');
            url.searchParams.delete('from_offer');
            url.searchParams.delete('from_offer_lang');
            history.replaceState(null, '', url);
            unavailable.hidden = true;
            submit.disabled = false;
            service.focus();
        });
    }
    function clearResult() {
        result.hidden = true;
        delete result.dataset.state;
        submit.textContent = copy.submit!;
    }
    form.addEventListener('input', (event) => {
        if (event.target === field) field.dataset.touched = 'true';
        updateProgress();
        clearResult();
        const edited = fields.find((item) => item === event.target);
        if (edited?.getAttribute('aria-invalid') === 'true') validate(edited);
    });
    channel.addEventListener('change', updateContact);
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (submit.disabled) return;
        clearResult();
        const invalid = fields.filter((field) => !validate(field));
        if (invalid.length) {
            invalid[0].focus();
            return;
        }
        const data = Object.fromEntries(
            fields.map((field) =>
                field === contact
                    ? ['contact', contactValue(field.value)]
                    : [field.id, field.value],
            ),
        );
        const payload = {
            ...data,
            ...briefAttribution(
                new URLSearchParams(location.search),
                document.referrer,
                location.origin,
                chosen.map((offer) => offer.id),
            ),
            offerIds: chosen.map((o) => o.id),
        };
        const fingerprint = JSON.stringify(payload);
        if (lastPayload && lastPayload !== fingerprint)
            requestId = crypto.randomUUID();
        lastPayload = fingerprint;
        const controls = pick<HTMLFieldSetElement>('fieldset');
        controls.disabled = true;
        submit.textContent = copy.lang === 'fr' ? 'Enregistrement…' : 'Saving…';
        let state = 'error';
        try {
            const response = await fetch('/' + copy.lang + '/contact', {
                method: 'POST',
                headers: submissionHeaders(),
                body: JSON.stringify({ ...payload, id: requestId }),
            });
            state = response.ok
                ? 'success'
                : response.status === 429
                  ? 'rate-limit'
                  : response.status === 409
                    ? 'conflict'
                    : 'error';
        } catch {
            // The server may already have received it. Retry with the same ID.
        } finally {
            controls.disabled = false;
        }
        result.dataset.state = state;
        pick('#brief-error').hidden = state !== 'error';
        pick('#brief-conflict').hidden = state !== 'conflict';
        pick('#brief-rate-limit').hidden = state !== 'rate-limit';
        pick('#brief-success').hidden = state !== 'success';
        result.hidden = false;
        submit.textContent =
            state === 'error' || state === 'rate-limit'
                ? copy.retry!
                : copy.submit!;
        const notice = pick('#brief-' + state + ' p');
        notice.focus({ preventScroll: true });
        notice.scrollIntoView({ block: 'center', behavior: 'instant' });
    });
    pick('#brief-new').addEventListener('click', () => {
        requestId = crypto.randomUUID();
        lastPayload = '';
        clearResult();
        submit.focus();
    });
    pick('#brief-download').addEventListener('click', () => {
        const rows = fields
            .filter((field) => field.value.trim())
            .map((field) => {
                const label = pick(
                    'label[for="' + field.id + '"] span',
                ).textContent;
                const value =
                    field instanceof HTMLSelectElement
                        ? field.selectedOptions[0].text
                        : field.value.trim();
                return label + '\n' + value;
            });
        const url = URL.createObjectURL(
            new Blob(['\uFEFF' + rows.join('\n\n')], {
                type: 'text/plain;charset=utf-8',
            }),
        );
        const link = document.createElement('a');
        link.href = url;
        link.download =
            copy.lang === 'fr'
                ? 'elcomware-demande.txt'
                : 'elcomware-brief.txt';
        form.append(link);
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 2000);
    });
    updateContact();
    pick<HTMLFieldSetElement>('fieldset').disabled = false;
    pick('.brief-progress').hidden = false;
    updateProgress();
}
