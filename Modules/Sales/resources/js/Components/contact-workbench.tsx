import '@Modules/Sales/resources/css/contacts.css';
import { usePage } from '@inertiajs/react';
import { Button } from '@/components/design-system/Button';
import {
    DataTable,
    type DataColumn,
} from '@/components/design-system/DataTable';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { Panel } from '@/components/design-system/Panel';
import { PersonAvatar } from '@/components/design-system/PersonAvatar';
import { SplitPane } from '@/components/design-system/SplitPane';
import { actionIcons } from '@/components/design-system/actionIcons';
import { tableVisit } from '@/components/design-system/tableVisit';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import {
    ArrowLeft,
    Building2,
    Search,
    Upload,
    UserRoundPlus,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { EnquiryForm, ImportProspects } from './directory';
import {
    Badge,
    blankLead,
    current,
    draftNote,
    isOpen,
    person,
    type Ctx,
    type Lead,
    type Stage,
} from './sales-model';
import {
    useProfile,
    stageLabel,
    type AccountChoice,
    type ContactPage,
    type Row,
} from './contact-model';
import { AccountPicker, AddAccount, AddContact } from './contact-forms';
import { AccountProfile, ProfilePanel } from './contact-profile';
export function ContactWorkbench({ c }: { c: Ctx }) {
    const { t } = useT();
    const format = useFormat();
    const {
        url,
        props: { contactPage },
    } = usePage<{ contactPage: ContactPage }>();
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
        [...c.leads, ...loose].map((row) => [row.id, row]),
    );
    const records = contactPage.ids.flatMap((id) => byId.get(id) ?? []);
    const [selected, setSelected] = useState('');
    const [accountView, setAccountView] = useState(false);
    const [explicitSelection, setExplicitSelection] = useState(false);
    const [revision, setRevision] = useState(0);
    const [toolbar, setToolbar] = useState<HTMLElement | null>(null);
    const [create, setCreate] = useState<'account' | 'contact' | 'find' | null>(
        null,
    );
    const [initialAccount, setInitialAccount] = useState<AccountChoice | null>(
        null,
    );
    const [lookup, setLookup] = useState<AccountChoice | null>(null);
    const [importing, setImporting] = useState(false);
    const [enquiry, setEnquiry] = useState<Lead | null>(null);
    const [message, setMessage] = useState('');
    const detailId = explicitSelection
        ? selected
        : contactPage.ids.includes(selected)
          ? selected
          : (contactPage.ids[0] ?? '');
    const row = byId.get(detailId);
    const { profile, state } = useProfile(c.base, detailId, revision);
    function select(id: string, explicit = false) {
        setSelected(id);
        setExplicitSelection(explicit);
        if (window.matchMedia('(max-width: 820px)').matches)
            requestAnimationFrame(() =>
                document
                    .querySelector('.contact-inspector')
                    ?.scrollIntoView({ block: 'start' }),
            );
    }
    function openLead(id: string) {
        c.go('contacts', id);
    }
    function chooseContact(account: AccountChoice | null) {
        setInitialAccount(account);
        setCreate('contact');
    }
    function refresh() {
        setRevision((n) => n + 1);
    }
    function newEnquiry(row: Row) {
        setEnquiry(row);
    }
    function move(row: Row, stage: Stage) {
        c.post('/leads/' + row.id + '/stage', { stage }, (ok, error) => {
            if (!ok) setMessage(error);
            else refresh();
        });
    }
    function assign(rows: Row[], schedule: boolean) {
        const ids = rows
            .filter((r) => !r.contactOnly && isOpen(r))
            .map((r) => r.id);
        if (ids.length)
            c.post(
                '/leads/bulk',
                { leads: ids, action: schedule ? 'schedule' : 'assign' },
                (ok, error) => {
                    if (!ok) setMessage(error);
                    else refresh();
                },
            );
    }
    const table = (
        <DataTable
            title={t('Contact directory')}
            id="sales-contact-register"
            allowExport={c.salesAccess.contactsExport}
            exportCurrentPage
            rows={records}
            serverState={contactPage.state}
            toolbarHost={toolbar}
            inlineFilters
            onQueryChange={(query) => {
                setExplicitSelection(false);
                tableVisit(url, query, [
                    'contactPage',
                    'contacts',
                    'leads',
                    'quotes',
                ]);
            }}
            columns={(
                [
                    {
                        key: 'name',
                        label: t('Contact'),
                        value: (r) => r.name,
                        render: (r) => (
                            <button
                                type="button"
                                className="contact-table-person"
                                aria-pressed={detailId === r.id}
                                onClick={() => select(r.id)}
                            >
                                <PersonAvatar
                                    person={{ id: r.id, name: r.name }}
                                    size={32}
                                />
                                <span
                                    title={
                                        r.name +
                                        (r.organisation
                                            ? ' · ' + r.organisation
                                            : '')
                                    }
                                >
                                    <strong>{r.name}</strong>
                                    <small>{r.organisation}</small>
                                </span>
                            </button>
                        ),
                        phone: 'title',
                    },
                    {
                        key: 'about',
                        label: t('Address'),
                        value: (r) => r.contact,
                        render: (r) => (
                            <span
                                className="contact-cell-address"
                                title={r.contact}
                            >
                                {r.contact || '—'}
                            </span>
                        ),
                        phone: 'meta',
                    },
                    {
                        key: 'source',
                        label: t('Source'),
                        value: (r) => r.source,
                        filter: true,
                        facetLabel: (v) => t(v),
                        render: (r) =>
                            r.contactOnly ? t('Account contact') : r.source,
                        phone: 'hide',
                    },
                    {
                        key: 'owner',
                        label: t('Owner'),
                        value: (r) => person(c, r.owner),
                        filter: true,
                        hidden: true,
                        render: (r) =>
                            r.owner ? person(c, r.owner) : t('Unassigned'),
                        phone: 'hide',
                    },
                    {
                        key: 'stage',
                        label: t('Stage'),
                        value: (r) => (r.contactOnly ? 'Contact' : r.stage),
                        filter: true,
                        facetLabel: (v) => t(stageLabel(v)),
                        render: (r) =>
                            r.contactOnly ? (
                                '—'
                            ) : (
                                <Badge
                                    value={r.stage}
                                    label={t(stageLabel(r.stage))}
                                />
                            ),
                        phone: 'meta',
                    },
                    ...(c.salesAccess.pipeline
                        ? [
                              {
                                  key: 'follow',
                                  label: t('Enquiries'),
                                  value: (r: Row) =>
                                      contactPage.counts[r.id] ?? 0,
                                  align: 'right' as const,
                                  phone: 'meta' as const,
                              },
                          ]
                        : []),
                ] satisfies DataColumn<Row>[]
            ).filter(
                (column) =>
                    c.salesAccess.pipeline ||
                    !['source', 'owner', 'stage'].includes(column.key),
            )}
            actions={
                c.salesAccess.pipeline
                    ? (r) => {
                          if (r.contactOnly)
                              return c.salesAccess.pipelineCreate
                                  ? [
                                        {
                                            icon: actionIcons.add,
                                            label: t('Add enquiry'),
                                            run: () => newEnquiry(r),
                                        },
                                    ]
                                  : [];
                          const q = current(c, r);
                          return [
                              {
                                  icon: actionIcons.open,
                                  label: t('View details'),
                                  run: () => openLead(r.id),
                              },
                              ...(c.salesAccess.pipelineDraft
                                  ? [
                                        {
                                            icon: actionIcons.draft,
                                            label: t('Draft outreach'),
                                            run: () => draftNote(c, r),
                                        },
                                    ]
                                  : []),
                              {
                                  icon: actionIcons.message,
                                  label: t('Messages'),
                                  run: () => c.go('inbox'),
                              },
                              ...(r.projectId
                                  ? [
                                        {
                                            icon: actionIcons.project,
                                            label: t('Open project'),
                                            run: () =>
                                                c.go(
                                                    'projects',
                                                    r.projectId ?? undefined,
                                                ),
                                        },
                                    ]
                                  : []),
                              ...((c.salesAccess.proposalsCreate &&
                                  isOpen(r)) ||
                              q
                                  ? [
                                        {
                                            icon: q
                                                ? actionIcons.proposal
                                                : actionIcons.add,
                                            label: t(
                                                q
                                                    ? 'Open proposal'
                                                    : 'Create proposal',
                                            ),
                                            run: () =>
                                                c.go(
                                                    'proposals',
                                                    q?.id || r.id,
                                                ),
                                        },
                                    ]
                                  : []),
                              ...(c.salesAccess.pipelineMove &&
                              r.stage === 'New'
                                  ? [
                                        {
                                            icon: actionIcons.start,
                                            label: t('Start discovery'),
                                            run: () => move(r, 'Discovery'),
                                        },
                                    ]
                                  : []),
                              ...(c.salesAccess.pipelineMove &&
                              r.stage === 'Lost'
                                  ? [
                                        {
                                            icon: actionIcons.reopen,
                                            label: t('Reopen enquiry'),
                                            run: () => move(r, 'New'),
                                        },
                                    ]
                                  : []),
                          ];
                      }
                    : undefined
            }
            bulk={
                c.salesAccess.pipelineUpdate || c.salesAccess.pipelineFollowUp
                    ? [
                          ...(c.salesAccess.pipelineUpdate
                              ? [
                                    {
                                        icon: actionIcons.assign,
                                        label: t('Assign open enquiries to me'),
                                        run: (rows: Row[]) =>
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
                                        run: (rows: Row[]) =>
                                            assign(rows, true),
                                    },
                                ]
                              : []),
                      ]
                    : undefined
            }
        />
    );
    const inspector =
        state === 'loading' ? (
            <Panel className="contact-inspector">
                <p role="status">{t('Loading contact details…')}</p>
            </Panel>
        ) : state === 'error' ? (
            <Panel className="contact-inspector">
                <p role="alert">{t('Could not load contact details.')}</p>
                <Button onClick={refresh}>{t('Try again')}</Button>
            </Panel>
        ) : profile && (!accountView || profile.contact || profile.lead) ? (
            <ProfilePanel
                profile={profile}
                row={row}
                accountView={accountView}
                openAccount={() => setAccountView(true)}
                openLead={openLead}
                addEnquiry={
                    c.salesAccess.pipelineCreate && row?.contactOnly
                        ? () => newEnquiry(row)
                        : undefined
                }
            />
        ) : (
            <Panel className="contact-inspector">
                <p>{t('Select a contact to see its details.')}</p>
            </Panel>
        );
    return (
        <div className="contact-workbench">
            {accountView ? (
                <Panel className="contact-top">
                    <Button
                        variant="ghost"
                        onClick={() => {
                            setAccountView(false);
                            setExplicitSelection(false);
                        }}
                    >
                        <ArrowLeft />
                        {t('Back to contacts')}
                    </Button>
                    {c.salesAccess.contactsCreate && profile?.account && (
                        <Button
                            variant="primary"
                            onClick={() => chooseContact(profile.account)}
                        >
                            <UserRoundPlus />
                            {t('Add contact')}
                        </Button>
                    )}
                </Panel>
            ) : (
                <Panel className="contact-top-shell">
                    <div className="contact-top">
                        <div className="contact-summary">
                            <strong>
                                {format.number(contactPage.state.total)}{' '}
                                {t('contacts')}
                            </strong>
                            <span>
                                {format.number(
                                    new Set(
                                        records
                                            .map((r) =>
                                                r.organisation
                                                    .trim()
                                                    .toLowerCase(),
                                            )
                                            .filter(Boolean),
                                    ).size,
                                )}{' '}
                                {t('organisations on this page')}
                            </span>
                        </div>
                        <div className="contact-actions">
                            {c.salesAccess.accounts && (
                                <Button
                                    variant="ghost"
                                    onClick={() => {
                                        setLookup(null);
                                        setCreate('find');
                                    }}
                                >
                                    <Search />
                                    {t('Find account')}
                                </Button>
                            )}
                            {c.salesAccess.accountsCreate && (
                                <Button onClick={() => setCreate('account')}>
                                    <Building2 />
                                    {t('Add account')}
                                </Button>
                            )}
                            {c.salesAccess.contactsCreate && (
                                <Button
                                    variant="primary"
                                    onClick={() => chooseContact(null)}
                                >
                                    <UserRoundPlus />
                                    {t('Add contact')}
                                </Button>
                            )}
                            {c.salesAccess.pipelineImport && (
                                <Button onClick={() => setImporting(true)}>
                                    <Upload />
                                    {t('Import prospects')}
                                </Button>
                            )}
                        </div>
                    </div>
                    <div className="contact-tools ew-table" ref={setToolbar} />
                </Panel>
            )}
            {message && <p role="status">{message}</p>}
            <SplitPane
                id="sales-contacts-profile"
                className="contact-split"
                stackBelow={980}
                defaultSize={62}
                min={48}
                max={72}
                startLabel={t('Contact directory')}
                endLabel={t('Contact profile')}
                start={
                    accountView ? (
                        profile?.account ? (
                            <AccountProfile
                                profile={profile}
                                chooseContact={(id) => select('c' + id, true)}
                                openLead={openLead}
                            />
                        ) : (
                            <Panel className="contact-account">
                                <p role="status">
                                    {t(
                                        state === 'error'
                                            ? 'Could not load contact details.'
                                            : 'Loading contact details…',
                                    )}
                                </p>
                            </Panel>
                        )
                    ) : (
                        table
                    )
                }
                end={inspector}
            />
            {create === 'account' && (
                <AddAccount
                    c={c}
                    close={() => setCreate(null)}
                    created={(account) => {
                        setCreate(null);
                        if (account) {
                            select('a' + account.id, true);
                            setAccountView(true);
                        }
                        refresh();
                    }}
                />
            )}
            {create === 'contact' && (
                <AddContact
                    c={c}
                    initialAccount={initialAccount}
                    close={() => setCreate(null)}
                    created={(id) => {
                        setCreate(null);
                        if (id) select('c' + id, true);
                        refresh();
                    }}
                />
            )}
            {create === 'find' && (
                <NativeModalFrame
                    className="contact-modal"
                    onRequestClose={() => setCreate(null)}
                    aria-label={t('Find account')}
                >
                    <header className="contact-modal-header">
                        <Building2 />
                        <h2>{t('Find account')}</h2>
                        <Button
                            variant="icon"
                            aria-label={t('Close')}
                            onClick={() => setCreate(null)}
                        >
                            <X />
                        </Button>
                    </header>
                    <div className="contact-form-body">
                        <AccountPicker
                            base={c.base}
                            value={lookup}
                            onChange={setLookup}
                        />
                    </div>
                    <footer className="contact-modal-footer">
                        <Button onClick={() => setCreate(null)}>
                            {t('Cancel')}
                        </Button>
                        <Button
                            variant="primary"
                            disabled={!lookup}
                            onClick={() => {
                                if (lookup) {
                                    select('a' + lookup.id, true);
                                    setAccountView(true);
                                    setCreate(null);
                                }
                            }}
                        >
                            {t('View details')}
                        </Button>
                    </footer>
                </NativeModalFrame>
            )}
            {importing && (
                <ImportProspects
                    c={c}
                    close={() => setImporting(false)}
                    done={(count) => {
                        setImporting(false);
                        setMessage(
                            t(
                                count === 1
                                    ? 'Added :count prospect to your pipeline. Open a record to review needs and prepare a proposal.'
                                    : 'Added :count prospects to your pipeline. Open a record to review needs and prepare a proposal.',
                                { count: format.number(count) },
                            ),
                        );
                        refresh();
                    }}
                />
            )}
            {enquiry && (
                <EnquiryForm
                    c={c}
                    lead={enquiry}
                    repeat
                    close={() => {
                        setEnquiry(null);
                        refresh();
                    }}
                />
            )}
        </div>
    );
}
