import { useForm } from '@inertiajs/react';
import { Button } from '@/components/design-system/Button';
import { Combobox, CheckboxField } from '@/components/design-system/Controls';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { useT } from '@/lib/i18n';
import { Building2, UserRoundPlus, Info, X } from 'lucide-react';
import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { duplicateAdvisory } from './directory';
import type { Ctx } from './sales-model';
import {
    countryChoices,
    kindLabel,
    statusLabel,
    useAccountChoices,
    type AccountChoice,
} from './contact-model';
export function AccountPicker({
    base,
    value,
    onChange,
    disabled,
    error,
}: {
    base: string;
    value: AccountChoice | null;
    onChange: (account: AccountChoice | null) => void;
    disabled?: boolean;
    error?: string;
}) {
    const { t } = useT();
    const choices = useAccountChoices(base, value);
    return (
        <>
            <Combobox
                label={t('Account')}
                name="account_id"
                options={choices.items.map((account) => ({
                    value: account.id,
                    label:
                        account.name +
                        (account.short_code ? ' · ' + account.short_code : ''),
                }))}
                value={value?.id ?? ''}
                placeholder={t('Choose an account')}
                required
                disabled={disabled}
                onChange={(id) =>
                    onChange(
                        choices.items.find(
                            (account) => String(account.id) === id,
                        ) ?? null,
                    )
                }
                remote={{
                    onSearch: choices.search,
                    pending: choices.state === 'loading',
                    emptyText: t(
                        choices.state === 'error'
                            ? 'Could not load accounts. Try again.'
                            : choices.state === 'loading'
                              ? 'Loading accounts…'
                              : 'No matching accounts',
                    ),
                    notice: choices.more
                        ? t(
                              'More accounts match. Search by name or short code.',
                          )
                        : undefined,
                }}
            />
            {value && (
                <small>
                    {t(kindLabel(value.kind))} · {t(statusLabel(value.status))}
                </small>
            )}
            {error && (
                <p className="contact-field-error" role="alert">
                    {error}
                </p>
            )}
        </>
    );
}
function Field({
    label,
    name,
    required,
    value,
    change,
    error,
    type = 'text',
    limit,
    placeholder,
    initial,
}: {
    label: string;
    name: string;
    required?: boolean;
    value: string;
    change: (value: string) => void;
    error?: string;
    type?: string;
    limit?: number;
    placeholder?: string;
    initial?: boolean;
}) {
    const id = 'contact-field-' + name;
    return (
        <div className="contact-field">
            <label htmlFor={id}>
                {label}{' '}
                {required && <span className="contact-required">*</span>}
            </label>
            <input
                id={id}
                name={name}
                required={required}
                type={type}
                value={value}
                maxLength={limit}
                placeholder={placeholder}
                aria-invalid={!!error}
                aria-describedby={error ? id + '-error' : undefined}
                data-dialog-initial-focus={initial ? 'true' : undefined}
                onChange={(e) => change(e.target.value)}
            />
            {error && (
                <small
                    id={id + '-error'}
                    className="contact-field-error"
                    role="alert"
                >
                    {error}
                </small>
            )}
        </div>
    );
}
function CreateFrame({
    title,
    description,
    icon,
    close,
    dirty,
    busy,
    submit,
    disabled,
    children,
}: {
    title: string;
    description: string;
    icon: ReactNode;
    close: () => void;
    dirty: boolean;
    busy: boolean;
    submit: (e: FormEvent) => void;
    disabled: boolean;
    children: ReactNode;
}) {
    const { t } = useT();
    const [confirm, setConfirm] = useState(false);
    const requestClose = () => {
        if (busy) return;
        if (dirty) setConfirm(true);
        else close();
    };
    return (
        <NativeModalFrame
            className="contact-modal"
            onRequestClose={requestClose}
            aria-label={title}
        >
            <form noValidate onSubmit={submit}>
                <header className="contact-modal-header">
                    <span className="v-icon-tile">{icon}</span>
                    <div>
                        <h2>{title}</h2>
                        <p>{description}</p>
                    </div>
                    <Button
                        variant="icon"
                        aria-label={t('Close')}
                        onClick={requestClose}
                    >
                        <X />
                    </Button>
                </header>
                <div className="contact-form-body">{children}</div>
                <footer className="contact-modal-footer">
                    {confirm ? (
                        <>
                            <span role="status">
                                {t('Discard unsaved changes?')}
                            </span>
                            <Button onClick={() => setConfirm(false)}>
                                {t('Keep editing')}
                            </Button>
                            <Button variant="danger" onClick={close}>
                                {t('Discard changes')}
                            </Button>
                        </>
                    ) : (
                        <>
                            <Button disabled={busy} onClick={requestClose}>
                                {t('Cancel')}
                            </Button>
                            <Button
                                type="submit"
                                variant="primary"
                                disabled={disabled}
                                loading={busy}
                            >
                                {title}
                            </Button>
                        </>
                    )}
                </footer>
            </form>
        </NativeModalFrame>
    );
}
function focusFirstError(errors: Record<string, unknown>) {
    const name = Object.keys(errors)[0];
    if (!name) return;
    requestAnimationFrame(() => {
        const dialog = Array.from(
            document.querySelectorAll<HTMLDialogElement>('dialog[open]'),
        ).at(-1);
        const target = dialog?.querySelector<HTMLElement>(
            '[name="' + CSS.escape(name) + '"]',
        );
        if (target?.classList.contains('vc-submit'))
            target.closest('.vc-wrap')?.querySelector('button')?.focus();
        else target?.focus();
    });
}
export function AddAccount({
    c,
    close,
    created,
}: {
    c: Ctx;
    close: () => void;
    created: (account: AccountChoice | null) => void;
}) {
    const { t, locale } = useT();
    const form = useForm({
        name: '',
        kind: 'institution',
        status: 'prospect',
        website: '',
        country: '',
        owner_id: '',
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        if (form.processing || !form.data.name.trim()) return;
        form.post(c.base + '/accounts', {
            preserveScroll: true,
            onError: focusFirstError,
            onSuccess: (page) => {
                const account = page.flash?.createdAccount;
                if (
                    account &&
                    typeof account === 'object' &&
                    'id' in account &&
                    typeof account.id === 'number' &&
                    'name' in account &&
                    typeof account.name === 'string' &&
                    'kind' in account &&
                    typeof account.kind === 'string' &&
                    'status' in account &&
                    typeof account.status === 'string'
                )
                    created({
                        id: account.id,
                        name: account.name,
                        kind: account.kind,
                        status: account.status,
                        short_code:
                            'short_code' in account &&
                            typeof account.short_code === 'string'
                                ? account.short_code
                                : null,
                    });
                else created(null);
            },
        });
    }
    return (
        <CreateFrame
            title={t('Add account')}
            description={t(
                'Register an organisation or client account before adding its people.',
            )}
            icon={<Building2 />}
            close={close}
            dirty={form.isDirty}
            busy={form.processing}
            submit={submit}
            disabled={!form.data.name.trim()}
        >
            <Field
                name="name"
                label={t('Account name')}
                required
                value={form.data.name}
                change={(v) => form.setData('name', v)}
                error={form.errors.name}
                limit={180}
                placeholder={t('Organisation or client name')}
                initial
            />
            <div className="contact-form-grid">
                <div className="contact-field">
                    <span>
                        {t('Account type')}{' '}
                        <span className="contact-required">*</span>
                    </span>
                    <Combobox
                        label={t('Account type')}
                        name="kind"
                        required
                        value={form.data.kind}
                        onChange={(v) => form.setData('kind', v)}
                        options={[
                            'institution',
                            'client',
                            'company',
                            'public',
                            'nonprofit',
                            'individual',
                            'partner',
                            'other',
                        ].map((value) => ({
                            value,
                            label: t(kindLabel(value)),
                        }))}
                    />
                    {form.errors.kind && (
                        <p className="contact-field-error">
                            {form.errors.kind}
                        </p>
                    )}
                </div>
                <div className="contact-field">
                    <span>
                        {t('Status')}{' '}
                        <span className="contact-required">*</span>
                    </span>
                    <Combobox
                        label={t('Status')}
                        name="status"
                        required
                        value={form.data.status}
                        onChange={(v) => form.setData('status', v)}
                        options={['prospect', 'active', 'inactive'].map(
                            (value) => ({
                                value,
                                label: t(statusLabel(value)),
                            }),
                        )}
                    />
                    {form.errors.status && (
                        <p className="contact-field-error">
                            {form.errors.status}
                        </p>
                    )}
                </div>
            </div>
            <Field
                name="website"
                label={t('Website (optional)')}
                value={form.data.website}
                change={(v) => form.setData('website', v)}
                error={form.errors.website}
                type="url"
                limit={512}
                placeholder="https://example.org"
            />
            <div className="contact-form-grid">
                <div className="contact-field">
                    <span>{t('Country (optional)')}</span>
                    <Combobox
                        label={t('Country (optional)')}
                        name="country"
                        options={[
                            { value: '', label: t('Not set') },
                            ...countryChoices(locale),
                        ]}
                        value={form.data.country}
                        onChange={(value) => form.setData('country', value)}
                    />
                    {form.errors.country && (
                        <p className="contact-field-error" role="alert">
                            {form.errors.country}
                        </p>
                    )}
                </div>
                <div className="contact-field">
                    <span>{t('Owner (optional)')}</span>
                    <Combobox
                        label={t('Owner (optional)')}
                        name="owner_id"
                        options={[
                            { value: '', label: t('Unassigned') },
                            ...c.members.map((m) => ({
                                value: m.id,
                                label: m.name,
                            })),
                        ]}
                        value={form.data.owner_id}
                        onChange={(v) => form.setData('owner_id', v)}
                    />
                    {form.errors.owner_id && (
                        <p role="alert" className="contact-field-error">
                            {form.errors.owner_id}
                        </p>
                    )}
                </div>
            </div>
            <div className="contact-note">
                <Info />
                {t('Client number and short code are assigned automatically.')}
            </div>
        </CreateFrame>
    );
}
export function AddContact({
    c,
    close,
    created,
    initialAccount,
}: {
    c: Ctx;
    close: () => void;
    created: (id: number | null) => void;
    initialAccount: AccountChoice | null;
}) {
    const { t } = useT();
    const [account, setAccount] = useState(initialAccount);
    const [newAccount, setNewAccount] = useState(false);
    const [advisory, setAdvisory] = useState<
        'none' | 'found' | 'unavailable' | 'checking'
    >('none');
    const form = useForm({
        account_id: initialAccount?.id ?? 0,
        name: '',
        job_title: '',
        email: '',
        phone: '',
        consented: false,
    });
    useEffect(() => {
        const contacts = [
            form.data.email.trim(),
            form.data.phone.trim(),
        ].filter(
            (value) =>
                /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value) ||
                (/^\+?[\d ().-]+$/.test(value) &&
                    /^\d{7,15}$/.test(value.replace(/\D/g, ''))),
        );
        if (!contacts.length) {
            setAdvisory('none');
            return;
        }
        const controller = new AbortController();
        setAdvisory('checking');
        const timer = setTimeout(() => {
            duplicateAdvisory(
                c.base,
                contacts,
                controller.signal,
                undefined,
                'contacts',
            )
                .then((matches) => {
                    if (!controller.signal.aborted)
                        setAdvisory(matches.length ? 'found' : 'none');
                })
                .catch(() => {
                    if (!controller.signal.aborted) setAdvisory('unavailable');
                });
        }, 350);
        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [c.base, form.data.email, form.data.phone]);
    function changeAccount(value: AccountChoice | null) {
        setAccount(value);
        form.setData('account_id', value?.id ?? 0);
    }
    function submit(event: FormEvent) {
        event.preventDefault();
        if (form.processing || !form.data.account_id || !form.data.name.trim())
            return;
        form.post(c.base + '/contacts', {
            preserveScroll: true,
            onError: focusFirstError,
            onSuccess: (page) => {
                const id = page.flash?.createdContactId;
                created(typeof id === 'number' ? id : null);
            },
        });
    }
    return (
        <>
            <CreateFrame
                title={t('Add contact')}
                description={t('Add a person to an existing account.')}
                icon={<UserRoundPlus />}
                close={close}
                dirty={form.isDirty}
                busy={form.processing}
                submit={submit}
                disabled={!form.data.account_id || !form.data.name.trim()}
            >
                <section className="contact-form-section">
                    <h3>
                        {t('Account')}{' '}
                        <span className="contact-required">*</span>
                        {c.salesAccess.accountsCreate && (
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() => setNewAccount(true)}
                            >
                                {t('Add account')}
                            </Button>
                        )}
                    </h3>
                    <AccountPicker
                        base={c.base}
                        value={account}
                        onChange={changeAccount}
                        error={form.errors.account_id}
                        disabled={form.processing}
                    />
                </section>
                <section className="contact-form-section">
                    <h3>{t('Personal details')}</h3>
                    <Field
                        name="name"
                        label={t('Full name')}
                        required
                        value={form.data.name}
                        change={(v) => form.setData('name', v)}
                        error={form.errors.name}
                        limit={160}
                        initial
                    />
                    <Field
                        name="job_title"
                        label={t('Job title')}
                        value={form.data.job_title}
                        change={(v) => form.setData('job_title', v)}
                        error={form.errors.job_title}
                        limit={120}
                    />
                    <div className="contact-form-grid">
                        <Field
                            name="email"
                            label={t('Email')}
                            type="email"
                            value={form.data.email}
                            change={(v) => form.setData('email', v)}
                            error={form.errors.email}
                            limit={254}
                            placeholder="name@example.org"
                        />
                        <Field
                            name="phone"
                            label={t('Phone')}
                            type="tel"
                            value={form.data.phone}
                            change={(v) => form.setData('phone', v)}
                            error={form.errors.phone}
                            limit={32}
                            placeholder="+228 …"
                        />
                    </div>
                    {advisory !== 'none' && (
                        <p role="status" className="contact-note">
                            <Info />
                            {t(
                                advisory === 'found'
                                    ? 'This address is already recorded. Review before adding.'
                                    : advisory === 'unavailable'
                                      ? 'Duplicate check unavailable. You can still save.'
                                      : 'Checking for duplicates…',
                            )}
                        </p>
                    )}
                </section>
                <section className="contact-form-section">
                    <h3>{t('Consent')}</h3>
                    <CheckboxField
                        label={t('Consent recorded')}
                        checked={form.data.consented}
                        onChange={(v) => form.setData('consented', v)}
                    />
                    <small>
                        {t('Only mark this if consent has already been given.')}
                    </small>
                    {form.errors.consented && (
                        <p role="alert" className="contact-field-error">
                            {form.errors.consented}
                        </p>
                    )}
                </section>
            </CreateFrame>
            {newAccount && c.salesAccess.accountsCreate && (
                <AddAccount
                    c={c}
                    close={() => setNewAccount(false)}
                    created={(value) => {
                        if (value) changeAccount(value);
                        setNewAccount(false);
                    }}
                />
            )}
        </>
    );
}
