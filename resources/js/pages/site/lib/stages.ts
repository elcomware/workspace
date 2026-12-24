import { money } from './model';
import { attachDiscovery } from './discoveryBrief';
import type { PublicEntry } from './model';
import type { stageKeys } from './stageKeys';

function initStage(root: HTMLElement) {
    const develop = root.dataset.stage === 'develop';
    const lang = root.dataset.lang === 'fr' ? 'fr' : 'en';
    function get<T extends HTMLElement = HTMLElement>(
        selector: string,
        parent: HTMLElement = root,
    ) {
        return parent.querySelector<T>(selector)!;
    }
    const buttons = (id: string) => get<HTMLButtonElement>('#st-' + id);
    const form = get<HTMLFormElement>('.st-editor');
    const steps = () =>
        Array.from(form.querySelectorAll<HTMLElement>('.st-step'));
    const value = (name: string, parent: HTMLElement = form) =>
        get<HTMLInputElement>('[name=' + name + ']', parent).value.trim();
    const checks = () =>
        Array.from(
            form.querySelectorAll<HTMLInputElement>(
                '.st-checks:not([hidden]) input',
            ),
        );
    const target = () => get<HTMLInputElement>('[name=target]:checked').value;
    // The text nodes are localised by the same dictionary as the rest of the site.
    const t = (id: keyof typeof stageKeys) =>
        get('[data-st-phrase="' + id + '"]').textContent!;
    const number = get('#st-value');
    const list = get('#st-items');
    const advice = (step: HTMLElement) => {
        const option = get<HTMLOptionElement>('option:checked', step);
        return t(option.dataset.advice as keyof typeof stageKeys);
    };
    function item(title: string, detail?: string) {
        const li = document.createElement('li');
        if (detail) {
            const who = document.createElement('bdi');
            who.translate = false;
            who.textContent = title;
            li.append(who, detail);
        } else li.textContent = title;
        list.append(li);
    }

    function workflow() {
        const rows = steps();
        rows.forEach((step, i) => {
            const legend = get('.st-legend b', step);
            legend.dataset.number = legend.textContent = String(i + 1);
            get<HTMLButtonElement>('[data-move="-1"]', step).disabled = i === 0;
            get<HTMLButtonElement>('[data-move="1"]', step).disabled =
                i === rows.length - 1;
            get<HTMLButtonElement>('[data-delete]', step).disabled =
                rows.length === 1;
            get('.st-tip span', step).textContent = advice(step);
            const task = value('task', step);
            const owner = value('owner', step);
            if (task)
                item(
                    [task, owner].filter(Boolean).join(' · '),
                    owner ? advice(step) : t('unassigned'),
                );
        });
        buttons('add').disabled = rows.length >= 8;
        buttons('sample').hidden =
            rows.length > 1 ||
            !!value('task') ||
            !!value('owner') ||
            value('issue') !== 'none';
        number.dataset.number = number.textContent = String(
            list.childElementCount,
        );
    }

    function launch() {
        for (const group of form.querySelectorAll<HTMLElement>(
            '[data-group]',
        )) {
            group.hidden =
                group.dataset.group !== 'all' &&
                group.dataset.group !== target();
        }
        const active = checks();
        const missing = active.filter((input) => !input.checked);
        const done = active.length - missing.length;
        const progress = get<HTMLProgressElement>('progress');
        progress.max = active.length;
        progress.value = done;
        number.dataset.percent = String(done / active.length);
        number.textContent = Math.round((done / active.length) * 100) + '%';
        get('#st-open').hidden = !missing.length;
        missing.forEach((input) =>
            item(input.nextElementSibling!.textContent!),
        );
    }

    const panel = get<HTMLDetailsElement>('#st-services');
    const catalogue = get('#st-catalog');
    const chosen = () =>
        panel.open
            ? Array.from(
                  catalogue.querySelectorAll<HTMLInputElement>('input:checked'),
              )
            : [];
    const service = develop ? 'technology' : 'environment';
    function route(path: string) {
        const url = new URL('/' + lang + '/' + path + '/', location.origin);
        const selected = chosen().map((input) => input.value);
        url.searchParams.set('service', service);
        if (selected.length) url.searchParams.set('offers', selected.join(','));
        const locale = new URLSearchParams(location.search).get('locale');
        if (locale) url.searchParams.set('locale', locale);
        return url;
    }
    function updateQuote() {
        const selected = chosen();
        const total = selected.reduce(
            (sum, box) => sum + Number(box.dataset.price),
            0,
        );
        const amount = get('#st-total');
        const include = selected.length > 0;
        get('.st-total').hidden = !include;
        get('[data-plan-alone]').hidden = include;
        get('[data-together]').hidden = !include;
        if (include) {
            amount.dataset.money = String(total);
            amount.textContent = money(total, lang);
        } else {
            delete amount.dataset.money;
            amount.textContent = '';
        }
        const url = route('pricing');
        get('#st-quote').setAttribute('href', url.pathname + url.search);
    }
    // Retain explicitly declined options across target changes and recalculations.
    const declined = new Set<string>();
    let offers: PublicEntry[] | undefined;
    function recommendations() {
        if (!panel.open || !offers) return;
        const ids = develop
            ? ['offer-software']
            : [target() === 'web' ? 'offer-launch' : 'offer-environment'];
        if (develop && steps().some((s) => value('issue', s) === 'missing'))
            ids.push('offer-technology');
        if (
            !develop &&
            checks().some(
                (c) =>
                    !c.checked &&
                    ['practice', 'outage', 'support'].includes(c.value),
            )
        )
            ids.push('offer-training');
        catalogue.replaceChildren();
        for (const id of ids) {
            const content = offers.find(
                (o) => o.kind === 'offer' && o.id === id,
            )?.published;
            if (!content || content.service !== service) continue;
            const row = document.createElement('label');
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.dataset.price = String(content.price);
            checkbox.value = id;
            checkbox.checked = !declined.has(id);
            checkbox.addEventListener('change', () => {
                if (checkbox.checked) declined.delete(id);
                else declined.add(id);
                updateQuote();
            });
            const title = document.createElement('span');
            title.textContent = content[lang].title;
            title.id = 'st-title-' + id;
            const price = document.createElement('bdi');
            price.textContent = money(content.price, lang);
            price.dataset.money = String(content.price);
            row.append(checkbox, title, price);
            const details = document.createElement('a');
            details.textContent = t('details');
            details.href = '/' + lang + '/services/' + service + '/#' + id;
            details.target = '_blank';
            details.rel = 'noopener';
            details.setAttribute('aria-describedby', title.id);
            const item = document.createElement('div');
            item.append(row, details);
            catalogue.append(item);
        }
        get('#st-offers').hidden = !catalogue.childElementCount;
        get('#st-unavailable').hidden = !!catalogue.childElementCount;
        updateQuote();
    }

    function refresh() {
        list.replaceChildren();
        if (develop) workflow();
        else launch();
        get('#st-empty').hidden = !!list.childElementCount;
        recommendations();
    }
    function setupEditor() {
        const group = get('#st-steps');
        function append() {
            const step = group.firstElementChild!.cloneNode(
                true,
            ) as HTMLElement;
            step.querySelectorAll('input').forEach(
                (input) => (input.value = ''),
            );
            get<HTMLSelectElement>('select', step).value = 'none';
            group.append(step);
            return step;
        }
        buttons('sample').addEventListener('click', () => {
            const sample = [
                ['intake', 'reception', 'missing'],
                ['review', 'admissions', 'wait'],
                ['reply', 'director', 'handoff'],
            ] as const;
            sample.forEach(([task, owner, issue], i) => {
                const step = i ? append() : steps()[0];
                get<HTMLInputElement>('[name=task]', step).value = t(task);
                get<HTMLInputElement>('[name=owner]', step).value = t(owner);
                get<HTMLSelectElement>('select', step).value = issue;
            });
            refresh();
            get('input', group).focus();
        });
        buttons('add').addEventListener('click', () => {
            const step = append();
            refresh();
            get('input', step).focus();
        });
        group.addEventListener('click', (event) => {
            const button = (event.target as Element).closest('button');
            if (!button || button.disabled) return;
            const step = button.closest<HTMLElement>('.st-step')!;
            const previous = step.previousElementSibling;
            const next = step.nextElementSibling;
            let focused = step;
            if (button.hasAttribute('data-delete')) {
                focused = (next ?? previous) as HTMLElement;
                step.remove();
            } else if (button.dataset.move === '1') next?.after(step);
            else previous?.before(step);
            refresh();
            get('input', focused).focus();
        });
    }

    function summary(compact = false) {
        const lines = [get('#st-plan').textContent!];
        if (develop) {
            for (const step of steps()) {
                const task = value('task', step);
                const owner = value('owner', step);
                const label = get('.st-legend', step).textContent!;
                const issue = get('option:checked', step).textContent!;
                lines.push(
                    '',
                    label + ' — ' + task,
                    owner ? t('owner') + ' — ' + owner : t('unassigned'),
                    t('bottleneck') + ' — ' + issue,
                );
                if (!compact) lines.push(advice(step));
            }
        } else {
            lines.push(
                get('[name=target]:checked').parentElement!.textContent!,
                t('percentage') + ' — ' + number.textContent,
            );
            if (value('lead')) lines.push(t('lead') + ' — ' + value('lead'));
            if (value('date')) lines.push(t('launch') + ' — ' + value('date'));
            for (const group of form.querySelectorAll<HTMLElement>(
                '.st-checks:not([hidden])',
            )) {
                lines.push('', get('legend', group).textContent!);
                for (const box of group.querySelectorAll('input')) {
                    lines.push(
                        (box.checked ? '[x] ' : '[ ] ') +
                            box.nextElementSibling!.textContent!,
                    );
                }
            }
            lines.push('', list.childElementCount ? t('open') : t('ready'));
            if (list.childElementCount)
                lines.push(
                    ...Array.from(list.children, (li) => '• ' + li.textContent),
                );
        }
        if (value('notes')) lines.push('', t('notes'), value('notes'));
        return lines.join('\n');
    }
    const print = () => {
        const [title, ...rest] = summary().split('\n');
        const blocks = rest.join('\n').trim().split(/\n\n/).filter(Boolean);
        get('[data-print-title]').textContent = title;
        const sections = blocks.map((block) => {
            const section = document.createElement('section');
            const [heading, ...lines] = block.split('\n');
            if (lines.length) {
                const h2 = document.createElement('h2');
                h2.textContent = heading;
                section.append(h2);
                const p = document.createElement('p');
                p.textContent = lines.join('\n');
                section.append(p);
            } else {
                const p = document.createElement('p');
                p.textContent = heading;
                section.append(p);
            }
            return section;
        });
        get('[data-print-sections]').replaceChildren(...sections);
    };
    window.addEventListener('beforeprint', print);
    buttons('print').addEventListener('click', () => {
        if (!form.reportValidity()) return;
        print();
        window.print();
    });
    buttons('download').addEventListener('click', () => {
        if (!form.reportValidity()) return;
        const link = document.createElement('a');
        link.download =
            (develop ? 'workflow-plan' : 'launch-check') +
            '-' +
            document.documentElement.lang +
            '.txt';
        link.href = URL.createObjectURL(
            new Blob(['\uFEFFElcomware\n', summary()], {
                type: 'text/plain;charset=utf-8',
            }),
        );
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 15000);
    });
    buttons('brief').addEventListener('click', () => {
        if (!form.reportValidity()) return;
        const url = route('contact');
        url.searchParams.set('goal', develop ? 'upgrade' : 'launch');
        const storage = get('#st-storage');
        const plan = summary();
        if (
            storage.hidden &&
            !attachDiscovery(url, plan.length > 2500 ? summary(true) : plan)
        ) {
            storage.hidden = false;
            return;
        }
        location.assign(url);
    });
    form.addEventListener('submit', (event) => event.preventDefault());
    if (develop) setupEditor();
    form.addEventListener('input', refresh);
    refresh();
    for (const key of ['download', 'print', 'brief'])
        buttons(key).disabled = false;
    // The plan works without the catalogue. A closed panel also means the visitor
    // is transferring just the plan, even if they looked at services earlier.
    let sequence = 0;
    panel.addEventListener('toggle', async () => {
        const current = ++sequence;
        catalogue.replaceChildren();
        get('#st-offers').hidden = true;
        get('#st-unavailable').hidden = true;
        get('#st-pending').hidden = !panel.open;
        updateQuote();
        offers = undefined;
        if (!panel.open) return;
        try {
            const response = await fetch('/api/public', {
                cache: 'no-store',
                signal: AbortSignal.timeout(5000),
            });
            if (!response.ok) throw Error();
            const result = await response.json();
            if (current !== sequence || !panel.open) return;
            offers = Array.isArray(result.entries) ? result.entries : [];
            recommendations();
        } catch {
            if (current === sequence) get('#st-unavailable').hidden = false;
        } finally {
            if (current === sequence) get('#st-pending').hidden = true;
        }
    });
}

document.querySelectorAll<HTMLElement>('.stage-tool').forEach(initStage);
