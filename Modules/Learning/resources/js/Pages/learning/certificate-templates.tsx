import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Award,
    Layers3,
    Palette,
    CheckCircle2,
    Plus,
    ChevronLeft,
    ChevronRight,
    Eye,
} from 'lucide-react';
import { useState } from 'react';
import { Panel } from '@/components/design-system/Panel';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { HelpTip } from '@/components/design-system/HelpTip';
import { useT, msg } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import type { Organization } from '../../Components/types';
import '@Modules/Learning/resources/css/learning.css';
import '@Modules/Learning/resources/css/learning-certificate-templates.css';

type PaletteKey = 'classic' | 'teal' | 'navy' | 'plum';
type Design = {
    id: number | null;
    version: number;
    label: string;
    palette: PaletteKey;
    publishedAt: string | null;
};
type Studio = {
    current: Design;
    rows: Design[];
    page: number;
    lastPage: number;
    palettes: PaletteKey[];
};
const labels: Record<PaletteKey, string> = {
    classic: msg('Classic certificate'),
    teal: msg('Teal & gold'),
    navy: msg('Navy & gold'),
    plum: msg('Plum & gold'),
};
export default function CertificateTemplates({
    organization,
    studio,
}: {
    organization: Organization;
    studio: Studio;
}) {
    const { t, locale } = useT(),
        f = useFormat(),
        base = '/work/' + organization.slug + '/learning',
        path = base + '/certificates/templates';
    const [palette, setPalette] = useState<PaletteKey>(studio.current.palette),
        [language, setLanguage] = useState(
            locale.startsWith('fr') ? 'fr' : 'en',
        ),
        [confirm, setConfirm] = useState(false),
        [previewFailed, setPreviewFailed] = useState(false);
    const form = useForm({
        label: '',
        palette: studio.current.palette,
        expectedVersion: studio.current.version,
    });
    const preview = path + '/preview/' + palette + '?locale=' + language;
    function choose(p: PaletteKey) {
        setPalette(p);
        setPreviewFailed(false);
        form.setData('palette', p);
    }
    function publish() {
        form.setData('expectedVersion', studio.current.version);
        setConfirm(true);
    }
    return (
        <main className="learning-workspace learning-template-studio op">
            <Head title={t('Certificate templates')} />
            <Panel
                title={
                    <span className="learning-template-heading">
                        <Award size={22} />
                        {t('Template studio')}
                    </span>
                }
                description={t(
                    'Design future certificates without changing issued documents.',
                )}
                actions={
                    <Link
                        className="learning-link"
                        href={base + '/certificates'}
                    >
                        <ArrowLeft size={16} />
                        {t('Issued certificates')}
                    </Link>
                }
            />
            <div className="learning-template-columns">
                <Panel
                    title={t('Certificate templates')}
                    actions={<Layers3 size={18} />}
                >
                    <div className="learning-template-current">
                        <CheckCircle2 size={17} />
                        <div>
                            <small>{t('Current design')}</small>
                            <strong>{studio.current.label}</strong>
                            <small>v{studio.current.version}</small>
                        </div>
                    </div>
                    <ul className="learning-template-list">
                        {[
                            {
                                id: null,
                                version: 0,
                                label: t('Classic certificate'),
                                palette: 'classic' as const,
                                publishedAt: null,
                            },
                            ...studio.rows,
                        ].map((d) => (
                            <li key={d.version}>
                                <button
                                    type="button"
                                    data-active={
                                        d.palette === palette &&
                                        d.version === studio.current.version
                                    }
                                    onClick={() => choose(d.palette)}
                                >
                                    <span
                                        className="learning-template-swatch"
                                        data-palette={d.palette}
                                        aria-hidden="true"
                                    />
                                    <span>
                                        <strong>{d.label}</strong>
                                        <small>
                                            v{d.version}
                                            {d.publishedAt
                                                ? ' · ' + f.date(d.publishedAt)
                                                : ''}
                                        </small>
                                    </span>
                                    <Eye size={15} />
                                </button>
                            </li>
                        ))}
                    </ul>
                    {studio.lastPage > 1 && (
                        <div className="learning-template-pagination">
                            <Button
                                variant="icon"
                                size="sm"
                                aria-label={t('Previous')}
                                disabled={studio.page <= 1}
                                onClick={() =>
                                    router.get(
                                        path,
                                        { page: studio.page - 1 },
                                        {
                                            preserveState: true,
                                            preserveScroll: true,
                                        },
                                    )
                                }
                            >
                                <ChevronLeft size={17} />
                            </Button>
                            <small>
                                {studio.page} / {studio.lastPage}
                            </small>
                            <Button
                                variant="icon"
                                size="sm"
                                aria-label={t('Next')}
                                disabled={studio.page >= studio.lastPage}
                                onClick={() =>
                                    router.get(
                                        path,
                                        { page: studio.page + 1 },
                                        {
                                            preserveState: true,
                                            preserveScroll: true,
                                        },
                                    )
                                }
                            >
                                <ChevronRight size={17} />
                            </Button>
                        </div>
                    )}
                </Panel>
                <Panel
                    title={t('Certificate preview')}
                    actions={
                        <Combobox
                            label={t('Language')}
                            value={language}
                            options={[
                                { value: 'en', label: t('English') },
                                { value: 'fr', label: t('French') },
                            ]}
                            onChange={(v) => {
                                setLanguage(v);
                                setPreviewFailed(false);
                            }}
                        />
                    }
                    className="learning-template-preview"
                >
                    <figure>
                        {previewFailed ? (
                            <p role="alert">
                                {t('Certificate preview unavailable')}
                            </p>
                        ) : (
                            <img
                                src={preview}
                                alt={t('Certificate design preview')}
                                onError={() => setPreviewFailed(true)}
                                width={3508}
                                height={2480}
                            />
                        )}
                        <figcaption>
                            {t('A4 landscape')} · {t(labels[palette])} ·{' '}
                            {t('Design preview only')}
                        </figcaption>
                    </figure>
                </Panel>
                <Panel
                    title={
                        <span className="learning-template-heading">
                            <Palette size={19} />
                            {t('New template')}
                        </span>
                    }
                >
                    <form
                        className="learning-template-form"
                        onSubmit={(e) => {
                            e.preventDefault();
                            publish();
                        }}
                    >
                        <label>
                            {t('Design name')}
                            <input
                                type="text"
                                required
                                maxLength={100}
                                value={form.data.label}
                                onChange={(e) =>
                                    form.setData('label', e.target.value)
                                }
                                placeholder={t('Certificate design')}
                            />
                        </label>
                        <fieldset>
                            <legend>
                                {t('Palette')}{' '}
                                <HelpTip label={t('Palette')}>
                                    {t(
                                        'Choose a supported certificate palette. The issuer, evidence and verification remain controlled by the learning record.',
                                    )}
                                </HelpTip>
                            </legend>
                            {studio.palettes.map((p) => (
                                <button
                                    type="button"
                                    key={p}
                                    aria-pressed={palette === p}
                                    data-active={palette === p}
                                    onClick={() => choose(p)}
                                >
                                    <span
                                        className="learning-template-swatch"
                                        data-palette={p}
                                    />
                                    <strong>{t(labels[p])}</strong>
                                    {palette === p && (
                                        <CheckCircle2 size={15} />
                                    )}
                                </button>
                            ))}
                        </fieldset>
                        <p>
                            {t('New versions apply only to future issuance.')}
                        </p>
                        {Object.values(form.errors).map((error, i) => (
                            <p role="alert" key={i}>
                                {String(error)}
                            </p>
                        ))}
                        <Button
                            variant="primary"
                            type="submit"
                            size="sm"
                            disabled={!form.data.label.trim()}
                        >
                            <Plus size={16} />
                            {t('Publish design')}
                        </Button>
                    </form>
                </Panel>
            </div>
            {confirm && (
                <NativeModalFrame
                    className="learning-modal"
                    aria-label={t('Publish design')}
                    onRequestClose={() => {
                        if (!form.processing) setConfirm(false);
                    }}
                >
                    <h2>{t('Publish design')}</h2>
                    <p>
                        {form.data.label} · {t(labels[palette])}
                    </p>
                    <p>{t('New versions apply only to future issuance.')}</p>
                    {Object.values(form.errors).map((error, i) => (
                        <p role="alert" key={i}>
                            {String(error)}
                        </p>
                    ))}
                    <div className="learning-template-actions">
                        <Button
                            size="sm"
                            variant="secondary"
                            disabled={form.processing}
                            onClick={() => setConfirm(false)}
                        >
                            {t('Cancel')}
                        </Button>
                        <Button
                            size="sm"
                            variant="primary"
                            loading={form.processing}
                            onClick={() =>
                                form.post(path, {
                                    onSuccess: () => {
                                        setConfirm(false);
                                        form.reset('label');
                                    },
                                    onError: () => setConfirm(false),
                                })
                            }
                        >
                            {t('Publish design')}
                        </Button>
                    </div>
                </NativeModalFrame>
            )}
        </main>
    );
}
