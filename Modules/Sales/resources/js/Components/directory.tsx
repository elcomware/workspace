import { useFormat } from '@/lib/format';
import { msg, useT } from '@/lib/i18n';
import { usePage } from '@inertiajs/react';
import { tableVisit } from '@/components/design-system/tableVisit';
import type { DataServerState } from '@/components/design-system/DataTable';
import {
    ArrowUpRight,
    BadgeCheck,
    BadgePlus,
    Compass,
    FileText,
    Palette,
    Laptop,
    LayoutGrid,
    Briefcase,
    CircleCheck,
    CalendarClock,
    BadgeDollarSign,
    Building2,
    CalendarDays,
    Columns3,
    GripVertical,
    Inbox,
    List,
    Plus,
    Search,
    Upload,
    UsersRound,
} from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { useBoardCards } from '@/components/design-system/BoardCards';
import { DataTable } from '@/components/design-system/DataTable';
import { DateField } from '@/components/design-system/DateField';
import { Button } from '@/components/design-system/Button';
import { HelpTip } from '@/components/design-system/HelpTip';
import {
    Avatar,
    Badge,
    blankLead,
    byLead,
    channels,
    contactKey,
    current,
    Dialog,
    draftNote,
    fieldText,
    goals,
    isOpen,
    keyFor,
    lanes,
    matched,
    money,
    offset,
    OwnerOptions,
    person,
    serviceNames,
    stamp,
    timeframes,
    title,
    today,
    useSalesFilter,
    useSalesToggle,
    type Ctx,
    type Lead,
    type Stage,
} from './sales-model';
import { actionIcons } from '@/components/design-system/actionIcons';
import { visiblePipelineStage } from './pipeline-stage';

const help = [
    'New enquiries appear here.',
    'Review the brief and arrange a call.',
    'Create a proposal for review.',
    'Accept a proposal to start delivery.',
];

const sampleSheet = [
    'name,organisation,contact,source,need,deliverables',
    'Nami Demo,Example Cooperative,nami@example.org,Referral,"Help field staff log reports, including offline",Mobile reporting form',
    'Isa Demo,Sample College,isa@example.org,Event,Train the admissions team,Staff training session',
].join('\n');

class ProspectSheetError extends Error {}

function readSheet(text: string) {
    const rows: string[][] = [];
    const input = text.replace(/^\uFEFF/, '').replace(/\r\n?/g, '\n');
    const first = input.split('\n')[0];
    const delimiter = first.includes('\t')
        ? '\t'
        : first.includes(';')
          ? ';'
          : ',';
    let quoted = false,
        word = '',
        row: string[] = [];
    for (let i = 0; i <= input.length; i++) {
        const char = input[i] ?? '\n';
        if (char === '"' && quoted && input[i + 1] === '"') {
            word += '"';
            i++;
        } else if (char === '"' && (quoted || word === '')) quoted = !quoted;
        else if (!quoted && (char === delimiter || char === '\n')) {
            row.push(word.trim());
            word = '';
            if (char === '\n') {
                if (row.some(Boolean)) rows.push(row);
                row = [];
            }
        } else word += char;
    }
    if (quoted)
        throw new ProspectSheetError(
            msg('A quoted cell is missing its closing quote.'),
        );
    if (rows.length < 2)
        throw new ProspectSheetError(
            msg('Include a heading row and at least one contact.'),
        );
    if (rows.length > 101)
        throw new ProspectSheetError(
            msg('Preview up to 100 contacts per file.'),
        );
    const names = rows.shift()!.map((s) => s.toLowerCase());
    if (!['name', 'contact', 'need'].every((key) => names.includes(key)))
        throw new ProspectSheetError(
            msg('Include name, contact and need in the first row.'),
        );
    if (new Set(names).size !== names.length)
        throw new ProspectSheetError(
            msg('Use a different heading for each column.'),
        );
    return rows.map((row, index) => {
        const get = (key: string) => row[names.indexOf(key)] || '';
        const contact = get('contact');
        const validEmail = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(contact);
        const validPhone =
            /^\+?[\d ().-]+$/.test(contact) &&
            /^\d{7,15}$/.test(contactKey(contact));
        const reason =
            row.length !== names.length
                ? msg('Check the number of columns')
                : !get('name') || !get('need')
                  ? msg('Missing name or need')
                  : !validEmail && !validPhone
                    ? msg('Invalid email or number')
                    : row.some((s) => s.length > 2500) ||
                        contact.length > 254 ||
                        get('name').length > 120 ||
                        get('organisation').length > 160
                      ? msg('Field too long')
                      : '';
        const source = get('source');
        return {
            id: String(index + 2),
            reason,
            contact,
            name: get('name'),
            organisation: get('organisation'),
            objective: get('need'),
            source: source || 'Imported list',
            sourceDefaulted: !source,
            deliverables: get('deliverables'),
        };
    });
}
type ImportRow = ReturnType<typeof readSheet>[number];

type DirectoryProps = {
    contactPage: {
        state: DataServerState;
        ids: string[];
        counts: Record<string, number>;
    };
};

export async function duplicateAdvisory(
    base: string,
    contacts: string[],
    signal: AbortSignal,
    brief?: string,
    scope?: 'contacts',
): Promise<number[]> {
    const csrf = document.cookie
        .split('; ')
        .find((x) => x.startsWith('XSRF-TOKEN='));
    const response = await fetch(base + '/duplicate-advisory', {
        method: 'POST',
        credentials: 'same-origin',
        signal,
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(csrf?.slice(11) ?? ''),
        },
        body: JSON.stringify({
            contacts,
            ...(brief === undefined ? {} : { brief }),
            ...(scope === undefined ? {} : { scope }),
        }),
    });
    if (!response.ok) throw Error('Duplicate advisory unavailable');
    const result = (await response.json()) as { matches?: unknown };
    if (
        !Array.isArray(result.matches) ||
        !result.matches.every(
            (index) =>
                Number.isInteger(index) &&
                index >= 0 &&
                index < contacts.length,
        )
    ) {
        throw Error('Duplicate advisory unavailable');
    }
    return result.matches;
}

export function ImportProspects({
    c,
    close,
    done,
}: {
    c: Ctx;
    close: () => void;
    done: (count: number) => void;
}) {
    const { t } = useT();
    const formatter = useFormat();
    const [text, setText] = useState('');
    const [rows, setRows] = useState<ImportRow[]>([]);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [source, setSource] = useState('');
    const [owner, setOwner] = useState(String(c.currentMemberId));
    const [service, setService] = useState('unsure');
    const [followUp, setFollowUp] = useState(offset(1));
    const [checking, setChecking] = useState(false);
    const check = useRef<AbortController | null>(null);
    useEffect(() => () => check.current?.abort(), []);
    const ready = rows.filter((r) => !r.reason);
    function change(t: string) {
        check.current?.abort();
        check.current = null;
        setChecking(false);
        setText(t);
        setRows([]);
        setError('');
    }
    async function inspect() {
        check.current?.abort();
        const controller = new AbortController();
        check.current = controller;
        setChecking(true);
        setError('');
        try {
            let parsed: ImportRow[];
            try {
                parsed = readSheet(text);
            } catch (err) {
                setError(
                    t(
                        err instanceof ProspectSheetError
                            ? err.message
                            : 'Could not read these rows.',
                    ),
                );
                return;
            }
            const contacts = parsed
                .filter((r) => !r.reason)
                .map((r) => r.contact);
            const matches = contacts.length
                ? await duplicateAdvisory(c.base, contacts, controller.signal)
                : [];
            if (controller.signal.aborted) return;
            const known = new Set(matches.map((i) => contactKey(contacts[i])));
            setRows(
                parsed.map((r) => {
                    const key = contactKey(r.contact);
                    const reason =
                        r.reason ||
                        (known.has(key) ? msg('Duplicate contact') : '');
                    if (!reason) known.add(key);
                    return { ...r, reason };
                }),
            );
        } catch {
            if (!controller.signal.aborted)
                setError(t('Could not check for duplicates. Try again.'));
        } finally {
            if (check.current === controller) {
                check.current = null;
                setChecking(false);
            }
        }
    }
    function add() {
        if (!ready.length || busy || !followUp) return;
        setBusy(true);
        c.post(
            '/leads/import',
            {
                rows: ready.map((r) => ({
                    name: r.name,
                    organisation: r.organisation,
                    contact: r.contact,
                    need: r.objective,
                    source: r.source,
                    deliverables: r.deliverables,
                })),
                owner_id: owner,
                service,
                source: source.trim(),
                follow_up: followUp,
            },
            (ok) => {
                setBusy(false);
                if (ok) done(ready.length);
                else
                    setError(
                        t(
                            'Could not import this batch. Review the records and try again.',
                        ),
                    );
            },
        );
    }
    return (
        <Dialog
            label={t('Import prospects')}
            closeLabel={t('Close')}
            close={() => {
                if (!busy) close();
            }}
        >
            <p className="sales-help">
                {t(
                    'Paste spreadsheet rows or open a CSV with a header. Include name, contact and need. Organisation, source and deliverables are optional. Separate deliverables with |.',
                )}
            </p>
            <div className="sales-import sales-import-workbench">
                <div className="sales-between sales-file-drop">
                    <input
                        aria-label={t('Prospect file')}
                        type="file"
                        accept=".csv,.tsv,text/csv"
                        onChange={async (e) => {
                            const file = e.currentTarget.files?.[0];
                            if (!file) return;
                            change('');
                            if (file.size > 250000)
                                return setError(
                                    t(
                                        'Please choose a file smaller than 250 KB.',
                                    ),
                                );
                            try {
                                change(await file.text());
                            } catch {
                                setError(
                                    t('Could not read the selected file.'),
                                );
                            }
                        }}
                    />
                    <button
                        className="sales-link"
                        onClick={() => change(sampleSheet)}
                    >
                        {t('Load example')}
                    </button>
                </div>
                <label>
                    {t('Prospect rows')}
                    <textarea
                        rows={4}
                        maxLength={250000}
                        placeholder={sampleSheet.split('\n')[0]}
                        value={text}
                        onChange={(e) => change(e.target.value)}
                    />
                </label>
                <div className="sales-grid">
                    <label>
                        {t('Assign to')}
                        <select
                            value={owner}
                            onChange={(e) => setOwner(e.target.value)}
                        >
                            <OwnerOptions members={c.members} />
                        </select>
                    </label>
                    <label>
                        {t('Service area')}
                        <select
                            value={service}
                            onChange={(e) => setService(e.target.value)}
                        >
                            {Object.entries(serviceNames).map(([id, label]) => (
                                <option key={id} value={id}>
                                    {t(label)}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        {t('Override source')}
                        <input
                            value={source}
                            maxLength={120}
                            placeholder={t('Keep source from file')}
                            onChange={(e) => setSource(e.target.value)}
                        />
                    </label>
                    <label>
                        {t('First follow-up')}
                        <DateField
                            label={t('First follow-up')}
                            value={followUp}
                            onChange={setFollowUp}
                            required
                        />
                    </label>
                </div>
                {!!rows.length && (
                    <div>
                        <strong className="sales-import-counts">
                            {t(':ready ready · :skipped skipped', {
                                ready: formatter.number(ready.length),
                                skipped: formatter.number(
                                    rows.length - ready.length,
                                ),
                            })}
                        </strong>
                        <div role="list" className="sales-preview">
                            {rows.map((r) => (
                                <div
                                    role="listitem"
                                    className="sales-between"
                                    key={r.id}
                                >
                                    <div>
                                        <strong>
                                            {r.id}. {r.name} · {r.organisation}
                                        </strong>
                                        <small>
                                            {r.contact} ·{' '}
                                            {source.trim() ||
                                                (r.sourceDefaulted
                                                    ? t('Imported list')
                                                    : r.source)}
                                        </small>
                                        <small>{r.objective}</small>
                                    </div>
                                    <Badge
                                        value={r.reason ? 'Lost' : 'Won'}
                                        label={t(r.reason || 'New prospect')}
                                    />
                                </div>
                            ))}
                        </div>
                    </div>
                )}
                {error && (
                    <p role="alert" className="sales-warn">
                        {error}
                    </p>
                )}
                <div className="sales-end">
                    <button
                        className="sales-btn"
                        disabled={busy}
                        onClick={close}
                    >
                        {t('Cancel')}
                    </button>
                    {rows.length ? (
                        <button
                            className="sales-btn sales-primary"
                            disabled={!ready.length || busy || !followUp}
                            onClick={add}
                        >
                            {t(
                                ready.length === 1
                                    ? 'Import :count prospect'
                                    : 'Import :count prospects',
                                { count: formatter.number(ready.length) },
                            )}
                        </button>
                    ) : (
                        <button
                            className="sales-btn sales-primary"
                            disabled={!text.trim() || checking}
                            onClick={inspect}
                        >
                            {checking
                                ? t('Checking for duplicates…')
                                : t('Review import')}
                        </button>
                    )}
                </div>
            </div>
        </Dialog>
    );
}

export function EnquiryForm({
    c,
    lead,
    close,
    repeat,
}: {
    c: Ctx;
    lead?: Lead;
    close: () => void;
    repeat?: boolean;
}) {
    const formatter = useFormat();
    const { t } = useT();
    const check = useRef<AbortController | null>(null);
    useEffect(() => () => check.current?.abort(), []);
    const edit = lead && !repeat;
    const [busy, setBusy] = useState(false);
    const [channel, setChannel] = useState<string>(lead?.preferred || 'email');
    const initial = edit ? lead : undefined;
    const checkedItems = initial?.requestedOffers || [];
    const standardItems = c.offers.map((o) => ({
        id: 'offer-' + o.id,
        offerId: o.id,
        label: o.name,
        price: Number(o.price_amount),
        currency: o.price_currency || c.organization.currency,
    }));
    const agreed = !!edit && (lead.stage === 'Won' || !!current(c, lead));
    const [error, setError] = useState('');
    async function save(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        if (busy) return;
        const form = new FormData(e.currentTarget);
        const get = (name: string) => fieldText(form, name);
        if (!get('name') || !get('objective') || !get('contact'))
            return setError(
                t('Add a contact name, reply address and project brief.'),
            );
        if (channel !== 'email' && !/^\+?[\d ().-]+$/.test(get('contact')))
            return setError(t('Use a phone number for this contact method.'));
        if (
            channel !== 'email' &&
            !/^\d{7,15}$/.test(get('contact').replace(/\D/g, ''))
        )
            return setError(t('Enter between 7 and 15 digits.'));
        const selected = form
            .getAll('catalogue')
            .filter((v): v is string => typeof v === 'string')
            .map((v) => Number(v.replace('offer-', '')));
        const keep = (lead?.requestedOffers || []).filter((o) =>
            o.id.startsWith('offer-'),
        );
        const data = {
            name: get('name'),
            organisation: get('organisation'),
            preferred: channel,
            contact: get('contact'),
            service: agreed ? lead.service : get('service') || 'unsure',
            goal: get('goal') || 'unsure',
            objective: get('objective'),
            deliverables: agreed
                ? (lead.requestedOffers || [])
                      .filter((o) => !o.id.startsWith('offer-'))
                      .map((o) => o.label)
                      .join('\n')
                : get('deliverables'),
            catalogue: agreed
                ? keep.map((o) => Number(o.id.replace('offer-', '')))
                : selected,
            budget: get('budget'),
            timeframe: get('timeframe') || 'flexible',
            owner_id: get('owner'),
            source: get('source') || 'Team',
            view: c.view,
        };
        setBusy(true);
        if (!edit && !repeat) {
            const controller = new AbortController();
            check.current = controller;
            setError('');
            try {
                const matches = await duplicateAdvisory(
                    c.base,
                    [data.contact],
                    controller.signal,
                    data.objective,
                );
                if (controller.signal.aborted) return;
                if (matches.length) {
                    setBusy(false);
                    return setError(
                        t(
                            'This contact already has an identical brief. Open that enquiry or add a different need.',
                        ),
                    );
                }
            } catch {
                if (!controller.signal.aborted) {
                    setBusy(false);
                    setError(t('Could not check for duplicates. Try again.'));
                }
                return;
            } finally {
                if (check.current === controller) check.current = null;
            }
        }
        c.post(
            edit ? '/leads/' + lead.id + '/brief' : '/leads',
            data,
            (ok, err) => {
                setBusy(false);
                if (ok) close();
                else setError(err);
            },
        );
    }
    const linked = edit
        ? c.leads.filter((l) => keyFor(l) === keyFor(lead)).length
        : 0;
    return (
        <Dialog
            label={t(
                edit
                    ? 'Edit contact and brief'
                    : c.view === 'contacts'
                      ? 'Add a contact and enquiry'
                      : 'New enquiry',
            )}
            closeLabel={t('Close')}
            close={() => {
                if (!busy) close();
            }}
        >
            <form
                className="sales-enquiry-form"
                onSubmit={save}
                onChange={() => {
                    if (!check.current) return;
                    check.current.abort();
                    check.current = null;
                    setBusy(false);
                }}
            >
                <p className="sales-help">
                    {linked > 1
                        ? t(
                              'Contact changes apply to all :count enquiries linked to this address.',
                              { count: formatter.number(linked) },
                          )
                        : t('Record the brief as the client described it.')}
                </p>
                <div className="sales-grid">
                    <h3 className="sales-wide sales-form-heading">
                        <UsersRound aria-hidden="true" /> {t('Contact')}
                    </h3>
                    <label>
                        {t('Contact name')}
                        <input
                            name="name"
                            data-dialog-initial-focus
                            required
                            defaultValue={lead?.name}
                            maxLength={120}
                        />
                    </label>
                    <label>
                        {t('Organisation')}
                        <input
                            name="organisation"
                            defaultValue={lead?.organisation}
                            maxLength={150}
                        />
                    </label>
                    <label>
                        {t('Preferred channel')}
                        <select
                            name="preferred"
                            value={channel}
                            onChange={(e) => setChannel(e.target.value)}
                        >
                            {Object.entries(channels).map(([key, name]) => (
                                <option value={key} key={key}>
                                    {t(name)}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        {t(
                            channel === 'email'
                                ? 'Email address'
                                : 'Phone number',
                        )}
                        <input
                            key={channel}
                            name="contact"
                            type={channel === 'email' ? 'email' : 'tel'}
                            defaultValue={
                                channel === lead?.preferred ? lead.contact : ''
                            }
                            required
                            maxLength={254}
                            placeholder={
                                channel === 'email'
                                    ? 'name@example.org'
                                    : '+228 …'
                            }
                        />
                    </label>
                    <h3 className="sales-wide sales-form-heading">
                        <FileText aria-hidden="true" /> {t('Project brief')}
                    </h3>
                    <label>
                        {t('Service')}
                        <select
                            name="service"
                            disabled={agreed}
                            defaultValue={initial?.service || 'unsure'}
                        >
                            {Object.entries(serviceNames).map(([key, name]) => (
                                <option value={key} key={key}>
                                    {t(name)}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        {t('Project type')}
                        <select
                            name="goal"
                            defaultValue={initial?.goal || 'unsure'}
                        >
                            {Object.entries(goals).map(([key, name]) => (
                                <option key={key} value={key}>
                                    {t(name)}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="sales-wide">
                        {t('Project brief')}
                        <textarea
                            name="objective"
                            rows={2}
                            defaultValue={initial?.objective}
                            required
                            maxLength={2500}
                            placeholder={t(
                                'What should change for the client?',
                            )}
                        />
                    </label>
                    {agreed ? (
                        <p className="sales-wide sales-help">
                            {t(
                                'Your proposal holds the agreed items. Revise it there to keep scope and pricing together.',
                            )}
                        </p>
                    ) : (
                        <div className="sales-wide sales-scope">
                            <label>
                                {t('Proposed deliverables')}
                                <textarea
                                    name="deliverables"
                                    rows={2}
                                    maxLength={2200}
                                    defaultValue={checkedItems
                                        .filter(
                                            (o) => !o.id.startsWith('offer-'),
                                        )
                                        .map((o) => o.label)
                                        .join('\n')}
                                    placeholder={t(
                                        'One custom item per line. Price each item in the proposal.',
                                    )}
                                />
                            </label>
                            {!!standardItems.length && (
                                <details open={!!checkedItems.length}>
                                    <summary>
                                        {t('Choose from the service catalogue')}
                                    </summary>
                                    {standardItems.map((o) => (
                                        <label key={o.id}>
                                            <input
                                                type="checkbox"
                                                name="catalogue"
                                                value={o.id}
                                                defaultChecked={checkedItems.some(
                                                    (item) => item.id === o.id,
                                                )}
                                            />
                                            <span>{o.label}</span>
                                            <small>
                                                {money(
                                                    formatter,
                                                    o.price,
                                                    o.currency,
                                                )}
                                            </small>
                                        </label>
                                    ))}
                                </details>
                            )}
                        </div>
                    )}
                    <h3 className="sales-wide sales-form-heading">
                        <CalendarDays aria-hidden="true" /> {t('Next step')}
                    </h3>
                    <label>
                        {t('Budget')}
                        <input
                            name="budget"
                            defaultValue={initial?.budget}
                            maxLength={120}
                            placeholder={t('Range and currency')}
                        />
                    </label>
                    <label>
                        {t('Timeframe')}
                        <select
                            name="timeframe"
                            defaultValue={initial?.timeframe || 'flexible'}
                        >
                            {Object.entries(timeframes).map(([key, name]) => (
                                <option key={key} value={key}>
                                    {t(name)}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        {t('Owner')}
                        <select
                            name="owner"
                            defaultValue={initial?.owner || c.currentMemberId}
                        >
                            <OwnerOptions members={c.members} />
                        </select>
                    </label>
                    <label>
                        {t('Source')}
                        <input
                            name="source"
                            list="prospect-sources"
                            required
                            defaultValue={initial?.source || 'Direct'}
                            maxLength={150}
                        />
                    </label>
                    <datalist id="prospect-sources">
                        {[
                            'Direct',
                            'Referral',
                            'LinkedIn',
                            'Phone',
                            'WhatsApp',
                            'Email',
                            'Event',
                            'Public opportunity',
                            'Partner',
                        ].map((label) => (
                            <option value={label} key={label} />
                        ))}
                    </datalist>
                </div>
                {error && (
                    <p role="alert" className="sales-warn">
                        {error}
                    </p>
                )}
                <div className="sales-end">
                    <button type="button" className="sales-btn" onClick={close}>
                        {t('Cancel')}
                    </button>
                    <button className="sales-btn sales-primary" disabled={busy}>
                        {t(edit ? 'Save changes' : 'Create enquiry')}
                    </button>
                </div>
            </form>
        </Dialog>
    );
}

type Row = Lead & { contactOnly?: boolean };

export function salesStageLabel(value: string): string {
    switch (value) {
        case 'Discovery':
            return 'Sales stage: Discovery';
        case 'Won':
            return 'Sales stage: Won';
        case 'Lost':
            return 'Sales stage: Lost';
        default:
            return value;
    }
}

function PipelineTable({
    c,
    records,
    contacts,
    move,
    addFor,
}: {
    c: Ctx;
    records: Row[];
    contacts: boolean;
    move: (id: string, stage: Stage) => void;
    addFor: (row: Row) => void;
}) {
    const formatter = useFormat();
    const { t } = useT();
    const {
        url,
        props: { contactPage },
    } = usePage<DirectoryProps>();
    const count = (l: Lead) => contactPage.counts[l.id] ?? 0;
    function assign(rows: Row[], schedule: boolean) {
        const ids = rows.filter((r) => !r.contactOnly && isOpen(r));
        if (!ids.length) return;
        c.post('/leads/bulk', {
            leads: ids.map((r) => r.id),
            action: schedule ? 'schedule' : 'assign',
        });
    }
    return (
        <DataTable
            id={contacts ? 'sales-contacts' : 'sales-pipeline'}
            allowExport={
                contacts
                    ? c.salesAccess.contactsExport
                    : c.salesAccess.pipelineExport
            }
            title={t(contacts ? 'Contact directory' : 'Opportunity register')}
            empty={t('No matching enquiries')}
            rows={records}
            serverState={contacts ? contactPage.state : undefined}
            onQueryChange={
                contacts
                    ? (query) =>
                          tableVisit(url, query, [
                              'contactPage',
                              'contacts',
                              'leads',
                              'quotes',
                          ])
                    : undefined
            }
            columns={[
                {
                    key: 'name',
                    label: t(contacts ? 'Contact' : 'Organisation'),
                    value: (l) => (contacts ? l.name : title(l)),
                    render: (l) => (
                        <div>
                            <button
                                className="sales-link"
                                onClick={() =>
                                    l.contactOnly
                                        ? addFor(l)
                                        : c.go(c.view, l.id)
                                }
                            >
                                {contacts ? l.name : title(l)}
                            </button>
                            <small>{contacts ? l.organisation : l.name}</small>
                        </div>
                    ),
                },
                {
                    key: 'about',
                    label: t(contacts ? 'Address' : 'Service'),
                    value: (l) =>
                        contacts ? l.contact : serviceNames[l.service],
                    filter: !contacts,
                    facetLabel: (value) => t(value),
                    render: (l) =>
                        contacts ? l.contact : t(serviceNames[l.service]),
                },
                {
                    key: 'source',
                    label: t('Source'),
                    value: (l) => l.source,
                    filter: true,
                    render: (l) =>
                        l.contactOnly ? t('Account contact') : l.source,
                },
                {
                    key: 'owner',
                    label: t('Owner'),
                    value: (l) => person(c, l.owner),
                    filter: contacts,
                    render: (l) =>
                        c.members.find((m) => m.id === l.owner)?.name ||
                        t('Unassigned'),
                },
                {
                    key: 'follow',
                    label: t(contacts ? 'Enquiries' : 'Follow-up'),
                    value: (l) =>
                        contacts
                            ? l.contactOnly
                                ? 0
                                : count(l)
                            : isOpen(l)
                              ? l.followUp
                              : '',
                    render: (l) =>
                        contacts
                            ? l.contactOnly
                                ? 0
                                : count(l)
                            : isOpen(l)
                              ? l.followUp
                                  ? stamp(formatter, l.followUp)
                                  : t('No date')
                              : t('Closed'),
                },
                {
                    key: 'stage',
                    label: t('Stage'),
                    value: (l) => (l.contactOnly ? 'Contact' : l.stage),
                    filter: contacts,
                    facetLabel: (value) => t(salesStageLabel(value)),
                    render: (l) =>
                        l.contactOnly ? (
                            '—'
                        ) : (
                            <Badge
                                value={l.stage}
                                label={t(salesStageLabel(l.stage))}
                            />
                        ),
                },
            ]}
            actions={(l) => {
                if (l.contactOnly)
                    return !c.salesAccess.pipelineCreate
                        ? []
                        : [
                              {
                                  icon: actionIcons.add,
                                  label: t('Add enquiry'),
                                  run: () => addFor(l),
                              },
                          ];
                const q = current(c, l);
                return [
                    {
                        icon: actionIcons.open,
                        label: t('View details'),
                        run: () => c.go(c.view, l.id),
                    },
                    ...(c.salesAccess.pipelineDraft
                        ? [
                              {
                                  icon: actionIcons.draft,
                                  label: t('Draft outreach'),
                                  run: () => draftNote(c, l),
                              },
                          ]
                        : []),
                    {
                        icon: actionIcons.message,
                        label: t('Messages'),
                        run: () => c.go('inbox'),
                    },
                    ...(l.projectId
                        ? [
                              {
                                  icon: actionIcons.project,
                                  label: t('Open project'),
                                  run: () =>
                                      c.go(
                                          'projects',
                                          l.projectId ?? undefined,
                                      ),
                              },
                          ]
                        : []),
                    ...((c.salesAccess.proposalsCreate && isOpen(l)) || q
                        ? [
                              {
                                  icon: q
                                      ? actionIcons.proposal
                                      : actionIcons.add,
                                  label: q
                                      ? t('Open proposal')
                                      : t('Create proposal'),
                                  run: () => c.go('proposals', q?.id || l.id),
                              },
                          ]
                        : []),
                    ...(c.salesAccess.pipelineMove && l.stage === 'New'
                        ? [
                              {
                                  icon: actionIcons.start,
                                  label: t('Start discovery'),
                                  run: () => move(l.id, 'Discovery'),
                              },
                          ]
                        : []),
                    ...(c.salesAccess.pipelineMove && l.stage === 'Lost'
                        ? [
                              {
                                  icon: actionIcons.reopen,
                                  label: t('Reopen enquiry'),
                                  run: () => move(l.id, 'New'),
                              },
                          ]
                        : []),
                ];
            }}
            bulk={
                c.salesAccess.pipelineUpdate || c.salesAccess.pipelineFollowUp
                    ? [
                          ...(c.salesAccess.pipelineUpdate
                              ? [
                                    {
                                        icon: actionIcons.assign,
                                        label: t('Assign open enquiries to me'),
                                        run: (rows: Lead[]) =>
                                            assign(rows, false),
                                    },
                                ]
                              : []),
                          ...(c.salesAccess.pipelineFollowUp
                              ? [
                                    {
                                        icon: actionIcons.followUp,
                                        label: t(
                                            'Follow up open enquiries tomorrow',
                                        ),
                                        run: (rows: Lead[]) =>
                                            assign(rows, true),
                                    },
                                ]
                              : []),
                      ]
                    : undefined
            }
        />
    );
}

function SourceReport({ c }: { c: Ctx }) {
    const formatter = useFormat();
    const { t } = useT();
    const sources = Array.from(new Set(c.leads.map((l) => l.source))).map(
        (source) => {
            const leads = c.leads.filter((l) => l.source === source);
            const won = leads.filter((l) => l.stage === 'Won');
            const closed = leads.filter((l) => !isOpen(l));
            const accepted = won.reduce(
                (n, l) =>
                    n +
                    byLead(c, l)
                        .filter((q) => q.status === 'Accepted')
                        .reduce((a, q) => a + q.total, 0),
                0,
            );
            return {
                id: source || 'Unknown',
                source,
                leads: leads.length,
                won: won.length,
                closed: closed.length,
                rate: closed.length
                    ? Math.round((won.length * 100) / closed.length)
                    : -1,
                accepted,
            };
        },
    );
    return (
        <details className="sales-sources">
            <summary>
                {t('Source performance · :count', {
                    count: formatter.number(sources.length),
                })}
            </summary>

            <DataTable
                title={t('Acquisition channels')}
                allowExport={c.salesAccess.pipelineExport}
                help={t(
                    c.salesAccess.proposals
                        ? 'Win rate counts won enquiries as a share of all decided enquiries. Accepted value comes from approved proposals across the full pipeline.'
                        : 'Win rate counts won enquiries as a share of all decided enquiries.',
                )}
                rows={sources}
                columns={[
                    {
                        key: 'source',
                        label: t('Channel'),
                        value: (r) => r.source,
                    },
                    {
                        key: 'leads',
                        label: t('Enquiries'),
                        value: (r) => r.leads,
                    },
                    { key: 'won', label: t('Won'), value: (r) => r.won },
                    {
                        key: 'closed',
                        label: t('Decided'),
                        value: (r) => r.closed,
                    },
                    {
                        key: 'rate',
                        label: t('Win rate'),
                        value: (r) => r.rate,
                        render: (r) =>
                            r.rate < 0 ? t('Pending') : r.rate + '%',
                    },
                    ...(c.salesAccess.proposals
                        ? [
                              {
                                  key: 'value',
                                  label: t('Accepted'),
                                  value: (r: (typeof sources)[number]) =>
                                      r.accepted,
                                  render: (r: (typeof sources)[number]) =>
                                      money(
                                          formatter,
                                          r.accepted,
                                          c.organization.currency,
                                      ),
                              },
                          ]
                        : []),
                ]}
            />
        </details>
    );
}

export function Directory({ c }: { c: Ctx }) {
    const formatter = useFormat();
    const { t } = useT();
    const contacts = c.view === 'contacts';
    const [added, setAdded] = useState<Lead | true | false>(false);
    const [importing, setImporting] = useState(false);
    const [list, setList] = useSalesToggle(c, 'list');
    const [find, setFind] = useSalesFilter(c, 'find');
    const [owner, setOwner] = useSalesFilter(c, 'owner');
    const [stage, setStage] = useSalesFilter(c, 'stage');
    const [over, setOver] = useState('');
    const [due, setDue] = useSalesToggle(c, 'due');
    const [message, setMessage] = useState('');
    const visible = c.leads.filter(
        (l) =>
            (!owner || String(l.owner) === owner) &&
            visiblePipelineStage(l.stage, list, stage) &&
            (!due || (isOpen(l) && l.followUp && l.followUp <= today())) &&
            matched(
                find,
                l.name,
                l.organisation,
                l.contact,
                l.objective,
                serviceNames[l.service],
                l.source,
            ),
    );
    const {
        props: { contactPage },
    } = usePage<DirectoryProps>();
    const loose: Row[] = c.contacts.map((ct) => ({
        ...blankLead(),
        id: 'c' + ct.id,
        recordId: ct.id,
        accountId: ct.account_id,
        contactId: ct.id,
        name: ct.name,
        organisation: ct.account_name,
        preferred: ct.email ? 'email' : 'phone',
        contact: ct.email || ct.phone || '',
        source: 'Account contact',
        contactOnly: true,
    }));
    const byId = new Map<string, Row>(
        [...c.leads, ...loose].map((r) => [r.id, r]),
    );
    const records: Row[] = contacts
        ? contactPage.ids.flatMap((id) => byId.get(id) ?? [])
        : visible;
    const cards = useBoardCards(
        'sales',
        String(c.currentMemberId),
        records.filter((l) => l.stage !== 'Lost'),
        lanes.flatMap((lane) => {
            const first = c.leads.find((lead) => lead.stage === lane);
            return first ? [first.id] : [];
        }),
    );
    const active = c.leads.filter(isOpen);
    const pipelineTotals = new Map<string, number>();
    if (!contacts) {
        for (const lead of active) {
            const quote = current(c, lead);
            if (!quote) continue;
            const currency = quote.currency || c.organization.currency;
            pipelineTotals.set(
                currency,
                (pipelineTotals.get(currency) ?? 0) + quote.total,
            );
        }
    }
    const dueOn = today();
    const needsFollowUp = (lead: Lead) =>
        isOpen(lead) && Boolean(lead.followUp) && lead.followUp <= dueOn;
    const dueCount = c.leads.filter(needsFollowUp).length;
    const dueInView = contacts
        ? []
        : visible
              .filter(needsFollowUp)
              .sort((a, b) => a.followUp.localeCompare(b.followUp));
    const won = contacts ? 0 : c.leads.filter((l) => l.stage === 'Won').length;
    const reset = () => {
        setFind('');
        setOwner('');
        setStage('');
        setDue(false);
    };
    function move(leadId: string, target: Stage) {
        setOver('');
        const l = c.leads.find((item) => item.id === leadId);
        if (!l || l.stage === target) return;
        if (target === 'Won') {
            setMessage(
                t(
                    'Open the enquiry and accept its proposal in the client preview to sign the contract.',
                ),
            );
            return;
        }
        if (l.stage === 'Won') return;
        setMessage('');
        c.post('/leads/' + l.id + '/stage', { stage: target }, (ok, err) => {
            if (!ok) setMessage(err);
        });
    }
    return (
        <>
            <div className="sales-head sales-pipeline-head">
                <div>
                    {contacts ? (
                        <div className="sales-summary" aria-live="polite">
                            <span>
                                <UsersRound />{' '}
                                <strong>{contactPage.state.total}</strong>{' '}
                                {t('contacts')}
                            </span>
                            <span>
                                <Building2 />{' '}
                                <strong>
                                    {
                                        new Set(
                                            records
                                                .map((l) =>
                                                    l.organisation
                                                        .trim()
                                                        .toLowerCase(),
                                                )
                                                .filter(Boolean),
                                        ).size
                                    }
                                </strong>{' '}
                                {t('organisations on this page')}
                            </span>
                        </div>
                    ) : (
                        <div
                            className="sales-overview-heading"
                            data-workspace="sales"
                        >
                            <h1 className="sr-only">{t('Sales pipeline')}</h1>
                        </div>
                    )}
                </div>
                <div className="sales-actions">
                    {list && !contacts && (find || stage || owner || due) && (
                        <button className="sales-link" onClick={reset}>
                            {t('Clear board filters')}
                        </button>
                    )}
                    {!contacts && (
                        <HelpTip label={t('Sales stages')}>
                            {t(
                                'Open an enquiry to edit its stage. When the client accepts a shared proposal, the enquiry moves to Won and its contract is signed.',
                            )}
                        </HelpTip>
                    )}
                    {!contacts && (
                        <div
                            className="sales-toggle"
                            role="group"
                            aria-label={t('Pipeline view')}
                        >
                            <button
                                className="sales-icon"
                                aria-label={t('Board view')}
                                aria-pressed={!list}
                                onClick={() => {
                                    setList(false);
                                    if (list) reset();
                                    else setStage('');
                                }}
                            >
                                <Columns3 />
                                {t('Board')}
                            </button>
                            <button
                                className="sales-icon"
                                aria-label={t('List view')}
                                aria-pressed={list}
                                onClick={() => {
                                    setList(true);
                                    setFind('');
                                }}
                            >
                                <List />
                                {t('List')}
                            </button>
                        </div>
                    )}
                    {c.salesAccess.pipelineImport && (
                        <button
                            className="sales-btn sales-import-btn"
                            aria-label={t('Import prospects')}
                            onClick={() => setImporting(true)}
                        >
                            <Upload />
                            <span>{t('Import prospects')}</span>
                        </button>
                    )}
                    {c.salesAccess.pipelineCreate && (
                        <button
                            className="sales-btn sales-primary"
                            onClick={() => setAdded(true)}
                        >
                            <Plus />
                            {t(contacts ? 'Add contact' : 'New enquiry')}
                        </button>
                    )}
                </div>
            </div>
            {!contacts && (
                <div
                    className="sales-overview"
                    data-workspace="sales"
                    data-list={list}
                >
                    <div className="sales-overview-metrics" aria-live="polite">
                        {[
                            {
                                label: t('Follow-ups due'),
                                icon: CalendarDays,
                                values: [formatter.number(dueCount)],
                                tone: dueCount ? 'tone-warning' : '',
                            },
                            {
                                label: t('Open enquiries'),
                                icon: Inbox,
                                values: [formatter.number(active.length)],
                                tone: 'tone-info',
                            },
                            {
                                label: t('Value in proposals'),
                                icon: BadgeDollarSign,
                                tone: 'tone-warning',
                                values: pipelineTotals.size
                                    ? Array.from(
                                          pipelineTotals,
                                          ([currency, total]) =>
                                              money(formatter, total, currency),
                                      )
                                    : ['—'],
                            },
                            {
                                label: t('Won enquiries'),
                                icon: BadgeCheck,
                                values: [formatter.number(won)],
                                tone: 'tone-success',
                            },
                        ].map(({ label, icon: Icon, values, tone }) => (
                            <div className="sales-overview-metric" key={label}>
                                <span
                                    className={`v-icon-tile is-sm ${tone ?? ''}`}
                                >
                                    <Icon size={17} aria-hidden="true" />
                                </span>
                                <div>
                                    <p>{label}</p>
                                    {values.map((value, i) => (
                                        <strong key={i}>{value}</strong>
                                    ))}
                                </div>
                            </div>
                        ))}
                    </div>
                    {dueInView.length > 0 && !list && (
                        <section
                            className="sales-followups sales-followups-compact"
                            aria-label={t('Follow up next')}
                        >
                            <div className="sales-followup-heading">
                                <span className="v-icon-tile is-sm tone-warning">
                                    <CalendarDays
                                        size={16}
                                        aria-hidden="true"
                                    />
                                </span>
                                <h3>{t('Follow up next')}</h3>
                            </div>
                            {dueInView.slice(0, 1).map((lead) => (
                                <button
                                    key={lead.id}
                                    type="button"
                                    className="sales-followup"
                                    onClick={() => c.go('crm', lead.id)}
                                >
                                    <span>
                                        <strong>{title(lead)}</strong>
                                        {lead.nextAction && (
                                            <small>{lead.nextAction}</small>
                                        )}
                                    </span>
                                    <time dateTime={lead.followUp}>
                                        {formatter.date(lead.followUp)}
                                    </time>
                                    <ArrowUpRight
                                        size={15}
                                        aria-hidden="true"
                                    />
                                </button>
                            ))}
                        </section>
                    )}
                </div>
            )}
            {!contacts && (
                <div className="sales-toolbar">
                    {!list && (
                        <label className="sales-search">
                            <Search />
                            <input
                                aria-label={t('Search enquiries')}
                                placeholder={t(
                                    'Search people, clients or briefs',
                                )}
                                type="search"
                                value={find}
                                onChange={(e) => setFind(e.target.value)}
                            />
                        </label>
                    )}
                    <select
                        className="sales-select"
                        aria-label={t('Filter by owner')}
                        value={owner}
                        onChange={(e) => setOwner(e.target.value)}
                    >
                        <option value="">{t('All owners')}</option>
                        <OwnerOptions members={c.members} />
                    </select>
                    <button
                        className="sales-btn"
                        aria-pressed={due}
                        onClick={() => setDue(!due)}
                    >
                        <CalendarDays />
                        {t('Due now · :count', {
                            count: formatter.number(dueCount),
                        })}
                    </button>
                    {!list && cards.switcher}
                    {list && (
                        <select
                            className="sales-select"
                            aria-label={t('Filter by stage')}
                            value={stage}
                            onChange={(e) => setStage(e.target.value)}
                        >
                            <option value="">{t('All active and won')}</option>
                            {[...lanes, 'Lost' as const].map((value) => (
                                <option key={value} value={value}>
                                    {t(salesStageLabel(value))}
                                </option>
                            ))}
                        </select>
                    )}
                </div>
            )}
            {message && (
                <p role="status" className="sales-notice">
                    {message}
                </p>
            )}
            {!contacts && !list && records.length === 0 ? (
                <div className="sales-empty" data-workspace="sales">
                    <span className="v-icon-tile">
                        {c.leads.length ? (
                            <Search size={19} aria-hidden="true" />
                        ) : (
                            <Inbox size={19} aria-hidden="true" />
                        )}
                    </span>
                    <h3>
                        {t(
                            c.leads.length
                                ? 'No matches'
                                : 'Start your pipeline',
                        )}
                    </h3>
                    {c.leads.length ? (
                        <Button onClick={reset}>{t('Clear filters')}</Button>
                    ) : c.salesAccess.pipelineCreate ? (
                        <>
                            <p>
                                {t(
                                    'Create an enquiry or use the website project brief.',
                                )}
                            </p>
                            <Button
                                variant="primary"
                                onClick={() => setAdded(true)}
                            >
                                <Plus size={14} aria-hidden="true" />
                                {t('New enquiry')}
                            </Button>
                        </>
                    ) : (
                        <p>{t('No enquiries have been recorded yet.')}</p>
                    )}
                </div>
            ) : contacts || list ? (
                <PipelineTable
                    c={c}
                    records={records}
                    contacts={contacts}
                    move={move}
                    addFor={(row) =>
                        setAdded({ ...row, objective: '', source: 'Direct' })
                    }
                />
            ) : (
                <>
                    <div className="sales-board" data-workspace="sales">
                        {lanes.map((lane, i) => {
                            const group = records.filter(
                                (l) => l.stage === lane,
                            );
                            const LaneIcon = [
                                BadgePlus,
                                Compass,
                                FileText,
                                CircleCheck,
                            ][i];
                            return (
                                <section
                                    className="sales-lane"
                                    data-over={over === lane}
                                    key={lane}
                                    onDragOver={(e) => {
                                        if (
                                            lane === 'Won' ||
                                            !c.salesAccess.pipelineMove
                                        )
                                            return;
                                        e.preventDefault();
                                        setOver(lane);
                                    }}
                                    onDrop={(e) => {
                                        e.preventDefault();
                                        move(
                                            e.dataTransfer.getData(
                                                'text/plain',
                                            ),
                                            lane,
                                        );
                                    }}
                                >
                                    <h3 data-lane={lane}>
                                        <LaneIcon aria-hidden="true" />
                                        {t(salesStageLabel(lane))} ·{' '}
                                        {formatter.number(group.length)}
                                    </h3>
                                    {group.length === 0 && (
                                        <p className="sales-slot">
                                            {t(help[i])}
                                        </p>
                                    )}
                                    {group.map((l) => {
                                        const quote = current(c, l);
                                        const ServiceIcon =
                                            l.service === 'identity'
                                                ? Palette
                                                : l.service === 'technology'
                                                  ? Laptop
                                                  : l.service === 'environment'
                                                    ? Building2
                                                    : LayoutGrid;
                                        return (
                                            <article
                                                key={l.id}
                                                className="sales-card"
                                                data-open={cards.isOpen(l.id)}
                                                draggable={
                                                    isOpen(l) &&
                                                    c.salesAccess.pipelineMove
                                                }
                                                onDragStart={(e) => {
                                                    e.dataTransfer.setData(
                                                        'text/plain',
                                                        l.id,
                                                    );
                                                    setMessage('');
                                                }}
                                                onDragEnd={() => setOver('')}
                                            >
                                                <div
                                                    className="sales-card-heading"
                                                    data-draggable={
                                                        isOpen(l) &&
                                                        c.salesAccess
                                                            .pipelineMove
                                                    }
                                                >
                                                    {isOpen(l) &&
                                                        c.salesAccess
                                                            .pipelineMove && (
                                                            <GripVertical
                                                                className="sales-drag-grip"
                                                                aria-hidden="true"
                                                            />
                                                        )}
                                                    <span
                                                        className="v-icon-tile is-sm sales-service-icon"
                                                        data-service={l.service}
                                                    >
                                                        <ServiceIcon aria-hidden="true" />
                                                    </span>
                                                    <div className="sales-card-title">
                                                        <button
                                                            type="button"
                                                            title={title(l)}
                                                            onClick={() =>
                                                                c.go(
                                                                    'crm',
                                                                    l.id,
                                                                )
                                                            }
                                                        >
                                                            {title(l)}
                                                        </button>
                                                        <small>
                                                            {l.name}
                                                            {l.source
                                                                ? ' · ' +
                                                                  l.source
                                                                : ''}{' '}
                                                            ·{' '}
                                                            {t(
                                                                serviceNames[
                                                                    l.service
                                                                ],
                                                            )}
                                                        </small>
                                                    </div>
                                                    {cards.toggle(
                                                        l.id,
                                                        title(l),
                                                    )}
                                                </div>
                                                {cards.isOpen(l.id) && (
                                                    <div className="bc-details sales-card-detail">
                                                        {(quote ||
                                                            l.budget) && (
                                                            <p className="sales-card-value">
                                                                <Briefcase aria-hidden="true" />
                                                                <b>
                                                                    {quote
                                                                        ? money(
                                                                              formatter,
                                                                              quote.total,
                                                                              quote.currency,
                                                                          )
                                                                        : t(
                                                                              'Budget',
                                                                          ) +
                                                                          ': ' +
                                                                          l.budget}
                                                                </b>
                                                                {quote && (
                                                                    <Badge
                                                                        value={
                                                                            quote.status
                                                                        }
                                                                        label={t(
                                                                            quote.status,
                                                                        )}
                                                                    />
                                                                )}
                                                            </p>
                                                        )}
                                                        <div className="sales-card-owner">
                                                            <Avatar
                                                                name={person(
                                                                    c,
                                                                    l.owner,
                                                                )}
                                                            />
                                                            <small>
                                                                {person(
                                                                    c,
                                                                    l.owner,
                                                                )}
                                                            </small>
                                                            {l.stage ===
                                                            'Won' ? (
                                                                <Badge
                                                                    value="Won"
                                                                    label={t(
                                                                        'Won',
                                                                    )}
                                                                />
                                                            ) : (
                                                                <span
                                                                    className={
                                                                        l.followUp &&
                                                                        l.followUp <=
                                                                            dueOn
                                                                            ? 'sales-warn'
                                                                            : ''
                                                                    }
                                                                >
                                                                    <CalendarClock aria-hidden="true" />{' '}
                                                                    {l.followUp
                                                                        ? stamp(
                                                                              formatter,
                                                                              l.followUp,
                                                                          )
                                                                        : t(
                                                                              'No date',
                                                                          )}
                                                                </span>
                                                            )}
                                                        </div>
                                                        {l.stage === 'Won' &&
                                                            l.contractReference && (
                                                                <p className="sales-card-value">
                                                                    <FileText aria-hidden="true" />{' '}
                                                                    {
                                                                        l.contractReference
                                                                    }
                                                                </p>
                                                            )}
                                                        {isOpen(l) &&
                                                            l.nextAction && (
                                                                <div className="sales-next">
                                                                    <strong>
                                                                        {t(
                                                                            'Next step',
                                                                        )}
                                                                    </strong>
                                                                    <p>
                                                                        {
                                                                            l.nextAction
                                                                        }
                                                                    </p>
                                                                </div>
                                                            )}
                                                        {isOpen(l) &&
                                                            l.objective && (
                                                                <small className="sales-card-brief">
                                                                    <FileText aria-hidden="true" />{' '}
                                                                    {
                                                                        l.objective
                                                                    }
                                                                </small>
                                                            )}
                                                        <button
                                                            type="button"
                                                            className="sales-link sales-card-link"
                                                            onClick={() =>
                                                                c.go(
                                                                    'crm',
                                                                    l.id,
                                                                )
                                                            }
                                                        >
                                                            {t('Open enquiry')}{' '}
                                                            <ArrowUpRight aria-hidden="true" />
                                                        </button>
                                                    </div>
                                                )}
                                            </article>
                                        );
                                    })}
                                </section>
                            );
                        })}
                    </div>
                </>
            )}
            {!contacts && !!c.leads.length && <SourceReport c={c} />}
            {importing && (
                <ImportProspects
                    c={c}
                    close={() => setImporting(false)}
                    done={(n) => {
                        reset();
                        setList(false);
                        setImporting(false);
                        setMessage(
                            t(
                                n === 1
                                    ? 'Added :count prospect to your pipeline. Open a record to review needs and prepare a proposal.'
                                    : 'Added :count prospects to your pipeline. Open a record to review needs and prepare a proposal.',
                                { count: formatter.number(n) },
                            ),
                        );
                    }}
                />
            )}
            {added && (
                <EnquiryForm
                    c={c}
                    lead={added === true ? undefined : added}
                    repeat={added !== true}
                    close={() => setAdded(false)}
                />
            )}
        </>
    );
}
