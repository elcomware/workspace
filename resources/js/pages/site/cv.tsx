import { useT } from '@/lib/i18n';
import { useEffect, useRef, useState, type CSSProperties } from 'react';
import { Glyph } from './components/Glyph';
import { ShortHero } from './components/ShortHero';
import {
    SiteLayout,
    ownLayout,
    type SitePageProps,
} from './components/SiteLayout';
import { usePageMeta } from './content/titles';
import '@styles/site/cv.css';

type Template = 'classic' | 'modern' | 'ats';
type Font = 'sans' | 'serif' | 'system';
type Entry = {
    id: number;
    title: string;
    organisation: string;
    dates: string;
    details: string;
};
type Profile = {
    name: string;
    role: string;
    email: string;
    phone: string;
    location: string;
    link: string;
    summary: string;
    skills: string;
    languages: string;
};
const emptyProfile: Profile = {
    name: '',
    role: '',
    email: '',
    phone: '',
    location: '',
    link: '',
    summary: '',
    skills: '',
    languages: '',
};
const emptyEntry = (id: number): Entry => ({
    id,
    title: '',
    organisation: '',
    dates: '',
    details: '',
});
const active = (item: Entry) =>
    [item.title, item.organisation, item.dates, item.details].some((value) =>
        value.trim(),
    );
const lines = (value: string) =>
    value
        .split(/\r?\n/)
        .map((line) => line.trim())
        .filter(Boolean);

export default function CvPage({ lang, path, contact }: SitePageProps) {
    const { t } = useT();
    const meta = usePageMeta(lang, path);
    const [profile, setProfile] = useState<Profile>(emptyProfile);
    const [experience, setExperience] = useState<Entry[]>([emptyEntry(1)]);
    const [education, setEducation] = useState<Entry[]>([emptyEntry(2)]);
    const nextId = useRef(3);
    const [template, setTemplate] = useState<Template>('classic');
    const [font, setFont] = useState<Font>('sans');
    const [accent, setAccent] = useState('#37575c');
    const [compact, setCompact] = useState(false);
    const [photo, setPhoto] = useState('');
    const [photoError, setPhotoError] = useState(false);
    const [photoBusy, setPhotoBusy] = useState(false);
    const photoRef = useRef('');
    const photoRevision = useRef(0);
    const photoInput = useRef<HTMLInputElement>(null);
    const preview = useRef<HTMLElement>(null);
    const [long, setLong] = useState(false);
    const [resetConfirm, setResetConfirm] = useState(false);
    const templates = [
        ['classic', t('Classic'), t('Refined editorial layout')],
        ['modern', t('Modern'), t('Contemporary accent band')],
        ['ats', t('Plain ATS'), t('Simple single-column text')],
    ] as const;
    const fields: [keyof Profile, string, number, string?][] = [
        ['name', t('Full name'), 100],
        ['role', t('Professional title'), 100],
        ['email', t('Email'), 120, 'email'],
        ['phone', t('Phone'), 50, 'tel'],
        ['location', t('City or region'), 90],
        ['link', t('Portfolio or LinkedIn'), 180],
    ];
    const update = (key: keyof Profile, value: string) =>
        setProfile((current) => ({ ...current, [key]: value }));
    const disposePhoto = () => {
        if (photoRef.current) URL.revokeObjectURL(photoRef.current);
        photoRef.current = '';
    };
    useEffect(
        () => () => {
            photoRevision.current++;
            if (photoRef.current) URL.revokeObjectURL(photoRef.current);
        },
        [],
    );
    useEffect(() => {
        const paper = preview.current;
        if (!paper) return;
        const measure = () =>
            setLong(paper.offsetHeight > (paper.offsetWidth * 297) / 210 + 2);
        const observer = new ResizeObserver(measure);
        observer.observe(paper);
        measure();
        return () => observer.disconnect();
    }, []);

    async function choosePhoto(file: File | undefined) {
        if (!file) return;
        const ticket = ++photoRevision.current;
        setPhotoError(false);
        setPhotoBusy(true);
        let temporary = '';
        try {
            if (
                !['image/png', 'image/jpeg', 'image/webp'].includes(
                    file.type,
                ) ||
                file.size > 2 * 1024 * 1024 ||
                file.size === 0
            )
                throw new Error('photo');
            temporary = URL.createObjectURL(file);
            const image = new Image();
            image.src = temporary;
            await image.decode();
            if (
                !image.naturalWidth ||
                image.naturalWidth > 4096 ||
                image.naturalHeight > 4096
            )
                throw new Error('photo');
            if (ticket !== photoRevision.current) return;
            disposePhoto();
            photoRef.current = temporary;
            setPhoto(temporary);
            temporary = '';
        } catch {
            if (ticket === photoRevision.current) setPhotoError(true);
        } finally {
            if (temporary) URL.revokeObjectURL(temporary);
            if (ticket === photoRevision.current) {
                setPhotoBusy(false);
                if (photoInput.current) photoInput.current.value = '';
            }
        }
    }
    function removePhoto() {
        photoRevision.current++;
        disposePhoto();
        setPhoto('');
        setPhotoError(false);
        setPhotoBusy(false);
        if (photoInput.current) photoInput.current.value = '';
    }
    function clear() {
        setProfile({ ...emptyProfile });
        setExperience([emptyEntry(nextId.current++)]);
        setEducation([emptyEntry(nextId.current++)]);
        removePhoto();
        setResetConfirm(false);
    }
    function entryFields(
        items: Entry[],
        setItems: React.Dispatch<React.SetStateAction<Entry[]>>,
        kind: 'experience' | 'education',
    ) {
        const labels = [
            [
                'title',
                kind === 'experience' ? t('Job title') : t('Qualification'),
                100,
            ],
            [
                'organisation',
                kind === 'experience' ? t('Employer') : t('Institution'),
                100,
            ],
            ['dates', t('Dates'), 60],
        ] as const;
        const onChange = (
            id: number,
            key: keyof Omit<Entry, 'id'>,
            value: string,
        ) =>
            setItems((current) =>
                current.map((item) =>
                    item.id === id ? { ...item, [key]: value } : item,
                ),
            );
        return (
            <>
                {items.map((item, index) => (
                    <fieldset className="cv-entry" key={item.id}>
                        <legend>
                            {kind === 'experience'
                                ? t('Experience item')
                                : t('Education item')}{' '}
                            {index + 1}
                        </legend>
                        <div className="cv-fields">
                            {labels.map(([key, label, max]) => (
                                <label key={key}>
                                    {label}
                                    <input
                                        value={item[key]}
                                        maxLength={max}
                                        onChange={(event) =>
                                            onChange(
                                                item.id,
                                                key,
                                                event.target.value,
                                            )
                                        }
                                        dir="auto"
                                    />
                                </label>
                            ))}
                        </div>
                        <label>
                            {kind === 'experience'
                                ? t('Achievements or responsibilities')
                                : t('Relevant subjects or achievements')}
                            <textarea
                                value={item.details}
                                rows={3}
                                maxLength={420}
                                onChange={(event) =>
                                    onChange(
                                        item.id,
                                        'details',
                                        event.target.value,
                                    )
                                }
                                dir="auto"
                                placeholder={t('One achievement per line')}
                            />
                        </label>
                        <button
                            type="button"
                            className="cv-text-action"
                            onClick={() =>
                                setItems((current) =>
                                    current.filter(
                                        (entry) => entry.id !== item.id,
                                    ),
                                )
                            }
                        >
                            {t('Remove item')}
                        </button>
                    </fieldset>
                ))}
                <button
                    type="button"
                    disabled={items.length >= 5}
                    className="btn cv-add outline"
                    onClick={() =>
                        setItems((current) => [
                            ...current,
                            emptyEntry(nextId.current++),
                        ])
                    }
                >
                    <Glyph name="layers" size={17} />
                    {kind === 'experience'
                        ? t('Add experience')
                        : t('Add education')}
                </button>
            </>
        );
    }
    function showEntries(items: Entry[], title: string) {
        const filled = items.filter(active);
        return (
            filled.length > 0 && (
                <section className="cv-section">
                    <h2>{title}</h2>
                    {filled.map((item) => (
                        <div className="cv-record" key={item.id}>
                            <header>
                                <strong>{item.title}</strong>
                                <span>{item.dates}</span>
                            </header>
                            {item.organisation && (
                                <p className="cv-org">{item.organisation}</p>
                            )}
                            {lines(item.details).length > 0 && (
                                <ul>
                                    {lines(item.details).map((line, i) => (
                                        <li key={i}>{line}</li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    ))}
                </section>
            )
        );
    }
    const filled = profile.name.trim().length > 0;
    const populated =
        filled ||
        Object.values(profile).some((value) => value.trim()) ||
        experience.some(active) ||
        education.some(active);
    return (
        <SiteLayout lang={lang} path={path} contact={contact} {...meta}>
            <div className="wrap cv-designer">
                <ShortHero
                    icon="file"
                    eyebrow={t('Free tool')}
                    title={t('Create your CV')}
                    description={t(
                        'Build a clear, professional CV and save it as a PDF without creating an account.',
                    )}
                />
                <a className="btn cv-preview-jump outline" href="#cv-result">
                    {t('Go to preview')}
                </a>
                <div className="cv-desk">
                    <form
                        className="cv-editor"
                        autoComplete="off"
                        onSubmit={(event) => event.preventDefault()}
                    >
                        <div className="cv-privacy">
                            <Glyph name="shield" size={20} />
                            <p>
                                {t(
                                    'Your information and photo stay in this tab. Nothing is uploaded or saved.',
                                )}
                            </p>
                        </div>
                        <section className="cv-panel" aria-label={t('Design')}>
                            <h2>{t('Design')}</h2>
                            <div className="cv-template-options">
                                {templates.map(([id, label, description]) => (
                                    <label
                                        key={id}
                                        className="cv-template-choice"
                                        data-selected={template === id}
                                    >
                                        <input
                                            type="radio"
                                            checked={template === id}
                                            onChange={() => setTemplate(id)}
                                            name="cv-template"
                                        />
                                        <span
                                            className="cv-mini"
                                            data-template={id}
                                        >
                                            <i />
                                            <i />
                                            <i />
                                            <i />
                                        </span>
                                        <span>
                                            <strong>{label}</strong>
                                            <small>{description}</small>
                                        </span>
                                    </label>
                                ))}
                            </div>
                            <div className="cv-fields">
                                <label>
                                    {t('Font')}
                                    <select
                                        value={font}
                                        onChange={(event) =>
                                            setFont(event.target.value as Font)
                                        }
                                    >
                                        <option value="sans">
                                            {t('Modern sans serif')}
                                        </option>
                                        <option value="serif">
                                            {t('Traditional serif')}
                                        </option>
                                        <option value="system">
                                            {t('System font')}
                                        </option>
                                    </select>
                                </label>
                                <label>
                                    {t('Accent colour')}
                                    <input
                                        type="color"
                                        value={accent}
                                        disabled={template === 'ats'}
                                        onChange={(event) =>
                                            setAccent(event.target.value)
                                        }
                                    />
                                </label>
                            </div>
                            <label className="cv-check">
                                <input
                                    type="checkbox"
                                    checked={compact}
                                    onChange={(event) =>
                                        setCompact(event.target.checked)
                                    }
                                />
                                {t('Compact spacing')}
                            </label>
                        </section>
                        <section className="cv-panel">
                            <h2>{t('Personal details')}</h2>
                            <div className="cv-fields">
                                {fields.map(([key, label, max, type]) => (
                                    <label key={key}>
                                        {label}
                                        <input
                                            type={type ?? 'text'}
                                            maxLength={max}
                                            value={profile[key]}
                                            dir="auto"
                                            onChange={(event) =>
                                                update(key, event.target.value)
                                            }
                                        />
                                    </label>
                                ))}
                            </div>
                            {template !== 'ats' && (
                                <div className="cv-photo-control">
                                    <span>{t('Photo (optional)')}</span>
                                    <button
                                        type="button"
                                        className="btn cv-add outline"
                                        disabled={photoBusy}
                                        onClick={() =>
                                            photoInput.current?.click()
                                        }
                                    >
                                        <Glyph name="folder" size={17} />
                                        {photo
                                            ? t('Change photo')
                                            : t('Choose photo')}
                                    </button>
                                    <input
                                        type="file"
                                        hidden
                                        aria-label={t('Choose photo')}
                                        accept="image/png,image/jpeg,image/webp"
                                        ref={photoInput}
                                        disabled={photoBusy}
                                        onChange={(event) =>
                                            void choosePhoto(
                                                event.target.files?.[0],
                                            )
                                        }
                                    />
                                    {photo && (
                                        <button
                                            type="button"
                                            className="cv-text-action"
                                            onClick={removePhoto}
                                        >
                                            {t('Remove photo')}
                                        </button>
                                    )}
                                    {photoError && (
                                        <p role="alert">
                                            {t(
                                                'Choose a valid PNG, JPG or WebP under 2 MB.',
                                            )}
                                        </p>
                                    )}
                                </div>
                            )}
                            <label>
                                {t('Professional summary')}
                                <textarea
                                    rows={4}
                                    maxLength={500}
                                    value={profile.summary}
                                    onChange={(event) =>
                                        update('summary', event.target.value)
                                    }
                                    dir="auto"
                                />
                            </label>
                        </section>
                        <section className="cv-panel">
                            <h2>{t('Work experience')}</h2>
                            {entryFields(
                                experience,
                                setExperience,
                                'experience',
                            )}
                        </section>
                        <section className="cv-panel">
                            <h2>{t('Education and training')}</h2>
                            {entryFields(education, setEducation, 'education')}
                        </section>
                        <section className="cv-panel">
                            <h2>{t('Skills and languages')}</h2>
                            <label>
                                {t('Skills')}
                                <textarea
                                    rows={3}
                                    maxLength={300}
                                    value={profile.skills}
                                    onChange={(event) =>
                                        update('skills', event.target.value)
                                    }
                                    placeholder={t(
                                        'Separate entries with commas',
                                    )}
                                    dir="auto"
                                />
                            </label>
                            <label>
                                {t('Languages')}
                                <textarea
                                    rows={2}
                                    maxLength={250}
                                    value={profile.languages}
                                    onChange={(event) =>
                                        update('languages', event.target.value)
                                    }
                                    placeholder={t(
                                        'Separate entries with commas',
                                    )}
                                    dir="auto"
                                />
                            </label>
                        </section>
                    </form>
                    <section
                        className="cv-result"
                        id="cv-result"
                        aria-label={t('Live preview')}
                    >
                        <div className="cv-result-bar">
                            <div>
                                <h2>{t('Live preview')}</h2>
                                <small>A4 · 210 × 297 mm</small>
                            </div>
                            <button
                                type="button"
                                className="btn"
                                disabled={!filled || photoBusy}
                                onClick={() => window.print()}
                            >
                                <Glyph name="print" size={18} />
                                {t('Print / Save PDF')}
                            </button>
                        </div>
                        <p className="cv-fit" aria-live="polite">
                            {long
                                ? t(
                                      'Longer CVs may need more pages. Shorten the text or use compact spacing for one page.',
                                  )
                                : t(
                                      'The preview updates as you type. Print or choose Save as PDF in the print dialog.',
                                  )}
                        </p>
                        <div className="cv-paper-stage">
                            <article
                                ref={preview}
                                className="cv-paper"
                                data-template={template}
                                data-font={font}
                                data-compact={compact}
                                style={
                                    { '--cv-accent': accent } as CSSProperties
                                }
                                aria-label={t('CV preview')}
                                translate="no"
                            >
                                <header className="cv-person">
                                    <div>
                                        <h1>
                                            {profile.name.trim() ||
                                                t('Your name')}
                                        </h1>
                                        {profile.role && (
                                            <p className="cv-role">
                                                {profile.role}
                                            </p>
                                        )}
                                        <p className="cv-contact">
                                            {[
                                                profile.email,
                                                profile.phone,
                                                profile.location,
                                                profile.link,
                                            ]
                                                .filter((value) => value.trim())
                                                .map((value, i) => (
                                                    <span key={i}>{value}</span>
                                                ))}
                                        </p>
                                    </div>
                                    {photo && template !== 'ats' && (
                                        <img
                                            src={photo}
                                            alt=""
                                            className="cv-photo"
                                        />
                                    )}
                                </header>
                                {profile.summary.trim() && (
                                    <section className="cv-section">
                                        <h2>{t('Professional summary')}</h2>
                                        <p>{profile.summary}</p>
                                    </section>
                                )}
                                {showEntries(experience, t('Work experience'))}
                                {showEntries(
                                    education,
                                    t('Education and training'),
                                )}
                                {profile.skills.trim() && (
                                    <section className="cv-section">
                                        <h2>{t('Skills')}</h2>
                                        <p>{profile.skills}</p>
                                    </section>
                                )}
                                {profile.languages.trim() && (
                                    <section className="cv-section">
                                        <h2>{t('Languages')}</h2>
                                        <p>{profile.languages}</p>
                                    </section>
                                )}
                                {!populated && (
                                    <p className="cv-empty">
                                        {t(
                                            'Start with your name and add your experience.',
                                        )}
                                    </p>
                                )}
                            </article>
                        </div>
                        <div className="cv-result-actions">
                            <a className="go" href="#main">
                                {t('Back to editor')}
                            </a>
                            {!resetConfirm ? (
                                <button
                                    className="cv-text-action"
                                    type="button"
                                    onClick={() => setResetConfirm(true)}
                                >
                                    {t('Clear CV')}
                                </button>
                            ) : (
                                <span className="cv-confirm">
                                    <span>
                                        {t('Clear all entered details?')}
                                    </span>
                                    <button
                                        type="button"
                                        className="btn outline"
                                        onClick={clear}
                                    >
                                        {t('Clear')}
                                    </button>
                                    <button
                                        type="button"
                                        className="cv-text-action"
                                        onClick={() => setResetConfirm(false)}
                                    >
                                        {t('Cancel')}
                                    </button>
                                </span>
                            )}
                        </div>
                    </section>
                </div>
            </div>
        </SiteLayout>
    );
}
CvPage.layout = ownLayout;
