import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { PersonAvatar } from '@/components/design-system/PersonAvatar';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import type { ReactNode } from 'react';
import {
    Activity,
    ArrowUpRight,
    Building2,
    Globe,
    Layers3,
    Link2,
    Mail,
    Phone,
    Plus,
    ShieldCheck,
    Tag,
    UserRound,
    UsersRound,
} from 'lucide-react';
import { Badge } from './sales-model';
import {
    countryName,
    kindLabel,
    statusLabel,
    stageLabel,
    safeWebsite,
    type RelatedEnquiry,
    type Profile,
    type Row,
} from './contact-model';
function Details({
    icon,
    label,
    children,
}: {
    icon: ReactNode;
    label: string;
    children: ReactNode;
}) {
    return (
        <div className="contact-detail-row">
            <dt>
                {icon}
                {label}
            </dt>
            <dd>{children || '—'}</dd>
        </div>
    );
}
function Consent({ value }: { value: string | null }) {
    const { t } = useT();
    return (
        <span className="contact-consent" data-recorded={!!value}>
            <ShieldCheck />
            {t(value ? 'Recorded' : 'Not recorded')}
        </span>
    );
}
function Website({ value }: { value: string | null }) {
    const href = value ? safeWebsite(value) : null;
    return href ? (
        <a href={href} target="_blank" rel="noreferrer">
            {value}
            <ArrowUpRight size={13} />
        </a>
    ) : (
        value || '—'
    );
}
function Related({
    rows,
    count,
    open,
}: {
    rows: RelatedEnquiry[];
    count: number;
    open: (id: string) => void;
}) {
    const { t } = useT();
    const format = useFormat();
    return (
        <div className="contact-related">
            <h3>
                <Layers3 />
                {t('Enquiries')} ({format.number(count)})
            </h3>
            {rows.length ? (
                rows.map((row) => (
                    <div className="contact-related-row" key={row.id}>
                        <div>
                            <strong>{row.title}</strong>
                            <small>{row.summary}</small>
                        </div>
                        <Badge
                            value={row.stage}
                            label={t(stageLabel(row.stage))}
                        />
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={() => open(row.id)}
                        >
                            {t('View details')}
                            <ArrowUpRight size={14} />
                        </Button>
                    </div>
                ))
            ) : (
                <p className="contact-empty">{t('No linked enquiries')}</p>
            )}
            {count > rows.length && (
                <small>
                    {t('Showing :shown of :total records', {
                        shown: format.number(rows.length),
                        total: format.number(count),
                    })}
                </small>
            )}
        </div>
    );
}
export function ProfilePanel({
    profile,
    row,
    accountView,
    openAccount,
    openLead,
    addEnquiry,
}: {
    profile: Profile;
    row?: Row;
    accountView: boolean;
    openAccount: () => void;
    openLead: (id: string) => void;
    addEnquiry?: () => void;
}) {
    const { t, locale } = useT();
    const contact = profile.contact;
    const account = profile.account;
    const heading = contact?.name ?? row?.name ?? account?.name ?? t('Contact');
    return (
        <Panel className="contact-inspector" aria-label={t('Contact profile')}>
            <div className="contact-profile-heading">
                <PersonAvatar
                    person={{
                        name: heading,
                        id: contact?.id ?? row?.id ?? account?.id,
                    }}
                    size={48}
                />
                <div>
                    <h2>{heading}</h2>
                    <p>{contact?.job_title ?? row?.organisation ?? ''}</p>
                </div>
            </div>
            {(contact || row) && (
                <dl className="contact-detail-group">
                    <Details label={t('Email')} icon={<Mail />}>
                        {contact
                            ? contact.email
                            : row?.preferred === 'email'
                              ? row.contact
                              : null}
                    </Details>
                    <Details label={t('Phone')} icon={<Phone />}>
                        {contact
                            ? contact.phone
                            : row && row.preferred !== 'email'
                              ? row.contact
                              : null}
                    </Details>
                    {contact && (
                        <Details label={t('Consent')} icon={<ShieldCheck />}>
                            <Consent value={contact.consent_at} />
                        </Details>
                    )}
                </dl>
            )}
            {account && (
                <dl className="contact-detail-group">
                    <Details label={t('Account')} icon={<Building2 />}>
                        {accountView ? (
                            account.name
                        ) : (
                            <Button
                                variant="ghost"
                                className="contact-text-link"
                                onClick={openAccount}
                            >
                                {account.name}
                            </Button>
                        )}
                    </Details>
                    <Details label={t('Account type')} icon={<Tag />}>
                        {t(kindLabel(account.kind))}
                    </Details>
                    <Details label={t('Status')} icon={<Activity />}>
                        <span
                            className="contact-account-status"
                            data-active={account.status === 'active'}
                        >
                            {t(statusLabel(account.status))}
                        </span>
                    </Details>
                    <Details label={t('Country')} icon={<Globe />}>
                        {account.country
                            ? countryName(account.country, locale) +
                              ' (' +
                              account.country +
                              ')'
                            : null}
                    </Details>
                    <Details label={t('Website')} icon={<Link2 />}>
                        <Website value={account.website} />
                    </Details>
                    <Details label={t('Owner')} icon={<UserRound />}>
                        {account.owner_name}
                    </Details>
                </dl>
            )}
            {profile.canViewEnquiries &&
                (contact && accountView ? (
                    <div className="contact-related">
                        <h3>
                            <Layers3 />
                            {t('Linked enquiries')} (
                            {profile.contact_enquiry_count})
                        </h3>
                        {profile.contact_enquiries.length ? (
                            profile.contact_enquiries.map((item) => (
                                <div
                                    className="contact-linked-row"
                                    key={item.id}
                                >
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => openLead(item.id)}
                                    >
                                        {item.title}
                                        <ArrowUpRight />
                                    </Button>
                                </div>
                            ))
                        ) : (
                            <p className="contact-empty">
                                {t('No linked enquiries')}
                            </p>
                        )}
                    </div>
                ) : (
                    contact && (
                        <Related
                            rows={profile.contact_enquiries}
                            count={profile.contact_enquiry_count}
                            open={openLead}
                        />
                    )
                ))}
            {!contact && profile.lead && (
                <div className="contact-related">
                    <h3>
                        <Layers3 />
                        {t('Enquiry')}
                    </h3>
                    <div className="contact-related-row">
                        <strong>{profile.lead.title}</strong>
                        <Badge
                            value={profile.lead.stage}
                            label={t(stageLabel(profile.lead.stage))}
                        />
                        <Button
                            size="sm"
                            onClick={() => openLead(profile.lead!.id)}
                        >
                            {t('View details')}
                        </Button>
                    </div>
                </div>
            )}
            {addEnquiry && (
                <Button onClick={addEnquiry}>
                    <Plus />
                    {t('Add enquiry')}
                </Button>
            )}
        </Panel>
    );
}
export function AccountProfile({
    profile,
    chooseContact,
    openLead,
}: {
    profile: Profile;
    chooseContact: (id: number) => void;
    openLead: (id: string) => void;
}) {
    const { t, locale } = useT();
    const format = useFormat();
    const account = profile.account;
    if (!account) return null;
    return (
        <Panel className="contact-account">
            <div className="contact-profile-heading">
                <span className="v-icon-tile">
                    <Building2 />
                </span>
                <div>
                    <h2>{account.name}</h2>
                    <p>
                        {t(kindLabel(account.kind))} ·{' '}
                        <span
                            className="contact-account-status"
                            data-active={account.status === 'active'}
                        >
                            {t(statusLabel(account.status))}
                        </span>
                    </p>
                </div>
            </div>
            <dl className="contact-account-meta">
                <Details label={t('Website')} icon={<Link2 />}>
                    <Website value={account.website} />
                </Details>
                <Details label={t('Country')} icon={<Globe />}>
                    {account.country
                        ? countryName(account.country, locale)
                        : null}
                </Details>
                <Details label={t('Owner')} icon={<UserRound />}>
                    {account.owner_name}
                </Details>
            </dl>
            <div className="contact-account-metrics">
                <span>
                    <UsersRound />
                    {t('People')}{' '}
                    <strong>{format.number(profile.people_count)}</strong>
                </span>
                {profile.canViewEnquiries && (
                    <span>
                        <Layers3 />
                        {t('Enquiries')}{' '}
                        <strong>{format.number(profile.enquiry_count)}</strong>
                    </span>
                )}
            </div>
            <div className="contact-related">
                <h3>
                    <UsersRound />
                    {t('People')} ({format.number(profile.people_count)})
                </h3>
                {profile.people.length ? (
                    <div className="contact-people-grid">
                        {profile.people.map((contact) => (
                            <div
                                className="contact-person-row"
                                key={contact.id}
                            >
                                <Button
                                    variant="ghost"
                                    className="contact-person-name"
                                    aria-pressed={
                                        profile.contact?.id === contact.id
                                    }
                                    onClick={() => chooseContact(contact.id)}
                                >
                                    <PersonAvatar
                                        person={{
                                            id: contact.id,
                                            name: contact.name,
                                        }}
                                        size={30}
                                    />
                                    <span>
                                        {contact.name}
                                        <small>
                                            {contact.job_title || '—'}
                                        </small>
                                    </span>
                                </Button>
                                <span>{contact.email ?? '—'}</span>
                                <span>{contact.phone ?? '—'}</span>
                                <Consent value={contact.consent_at} />
                            </div>
                        ))}
                    </div>
                ) : (
                    <p className="contact-empty">{t('No contacts yet')}</p>
                )}
                {profile.people_count > profile.people.length && (
                    <small>
                        {t('Showing :shown of :total records', {
                            shown: format.number(profile.people.length),
                            total: format.number(profile.people_count),
                        })}
                    </small>
                )}
            </div>
            {profile.canViewEnquiries && (
                <Related
                    rows={profile.enquiries}
                    count={profile.enquiry_count}
                    open={openLead}
                />
            )}
        </Panel>
    );
}
