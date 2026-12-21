import { cx } from './lib/cx';
import { ShortHero } from './components/ShortHero';
import { Glyph } from './components/Glyph';
import { useEffect } from 'react';
import {
    SiteLayout,
    ownLayout,
    type SitePageProps,
} from './components/SiteLayout';
import { pageMeta } from './content/titles';
import { stageCopy } from './lib/arabicStages';
import '../../../css/v11/site/stages.css';
import { downloadRoute } from '@/lib/media-slots';
export default function StageToolPage({ lang, path, contact }: SitePageProps) {
    const meta = pageMeta(lang, path);
    useEffect(() => {
        void import('./lib/stages');
    }, []);
    const stage = path === 'develop' ? 'develop' : 'deploy';
    const develop = stage === 'develop';
    const t = (id: keyof typeof stageCopy) =>
        stageCopy[id][lang === 'fr' ? 1 : 0];
    const challenges = [
        ['none', 'standard'],
        ['repeat', 'sync'],
        ['missing', 'fields'],
        ['wait', 'reminder'],
        ['handoff', 'notify'],
        ['search', 'index'],
    ] as const;
    const groups = [
        ['safety', 'web', 'monitor', ['devices', 'restore', 'permissions']],
        ['safety', 'space', 'armchair', ['access', 'comfort', 'equipment']],
        ['team', 'all', 'people', ['practice', 'outage', 'support']],
        ['approval', 'all', 'file', ['defects', 'files', 'signoff']],
    ] as const;
    const runtimePhrases = [
        'intake',
        'reception',
        'review',
        'admissions',
        'reply',
        'director',
        'unassigned',
        'details',
        'owner',
        'bottleneck',
        'percentage',
        'lead',
        'launch',
        'open',
        'ready',
        'notes',
        ...challenges.map(([, advice]) => advice),
    ] as const;
    const prefix = '/' + lang + '/';

    return (
        <SiteLayout lang={lang} path={path} contact={contact} {...meta}>
            <div
                className="wrap stage-tool"
                data-stage={stage}
                data-lang={lang}
            >
                <ShortHero
                    eyebrow={t(develop ? 'devLabel' : 'depLabel')}
                    title={t(stage)}
                    description={t(develop ? 'devIntro' : 'depIntro')}
                    icon={develop ? 'timeline' : 'rocket'}
                />
                <div className="st-workspace">
                    <form className="st-editor" autoComplete="off">
                        <h2 className="st-title">
                            {t(develop ? 'flow' : 'options')}
                        </h2>
                        <p className="st-instructions">
                            {t(develop ? 'hint' : 'checks')}
                        </p>
                        <a className="st-mobile-plan" href="#st-plan">
                            <Glyph name="down" size={18} />
                            {t('jump')}
                        </a>
                        {develop ? (
                            <>
                                <button
                                    type="button"
                                    id="st-sample"
                                    className="text-link"
                                >
                                    <Glyph name="idea" size={18} />
                                    {t('sample')}
                                </button>
                                <div id="st-steps">
                                    <fieldset className="st-step">
                                        <legend className="st-legend">
                                            <span>{t('step')}</span>{' '}
                                            <b data-number="1">1</b>
                                        </legend>
                                        <div className="st-step-tools">
                                            <button
                                                type="button"
                                                data-move="-1"
                                                title={t('up')}
                                                aria-label={t('up')}
                                                disabled
                                            >
                                                <Glyph name="up" size={20} />
                                            </button>
                                            <button
                                                type="button"
                                                data-move="1"
                                                title={t('down')}
                                                aria-label={t('down')}
                                                disabled
                                            >
                                                <Glyph name="down" size={20} />
                                            </button>
                                            <button
                                                type="button"
                                                data-delete
                                                title={t('remove')}
                                                aria-label={t('remove')}
                                                disabled
                                            >
                                                <Glyph name="close" size={18} />
                                            </button>
                                        </div>
                                        <label>
                                            {t('action')}
                                            <input
                                                name="task"
                                                maxLength={65}
                                                pattern=".*\S.*"
                                                placeholder={t('intake')}
                                                required
                                                dir="auto"
                                            />
                                        </label>
                                        <div className="st-pair">
                                            <label>
                                                {t('owner')}
                                                <input
                                                    name="owner"
                                                    maxLength={35}
                                                    placeholder={t('reception')}
                                                    dir="auto"
                                                />
                                            </label>
                                            <label>
                                                {t('bottleneck')}
                                                <select name="issue">
                                                    {challenges.map(
                                                        ([id, advice]) => (
                                                            <option
                                                                value={id}
                                                                data-advice={
                                                                    advice
                                                                }
                                                            >
                                                                {t(id)}
                                                            </option>
                                                        ),
                                                    )}
                                                </select>
                                            </label>
                                        </div>
                                        <p className="st-tip">
                                            <Glyph name="idea" size={18} />
                                            <span>{t('standard')}</span>
                                        </p>
                                    </fieldset>
                                </div>
                                <button
                                    type="button"
                                    className="st-add"
                                    id="st-add"
                                >
                                    <Glyph name="layers" size={19} />
                                    {t('add')}
                                </button>
                            </>
                        ) : (
                            <>
                                <div className="st-targets">
                                    {(['web', 'space'] as const).map((id) => (
                                        <label>
                                            <input
                                                type="radio"
                                                name="target"
                                                defaultValue={id}
                                                defaultChecked={id === 'web'}
                                            />
                                            <Glyph
                                                name={
                                                    id === 'web'
                                                        ? 'monitor'
                                                        : 'armchair'
                                                }
                                                size={19}
                                            />
                                            <span>{t(id)}</span>
                                        </label>
                                    ))}
                                </div>
                                <div className="st-pair">
                                    <label>
                                        {t('lead')}
                                        <input
                                            name="lead"
                                            maxLength={50}
                                            placeholder={t('director')}
                                            dir="auto"
                                        />
                                    </label>
                                    <label>
                                        {t('launch')}
                                        <input name="date" type="date" />
                                    </label>
                                </div>
                                {groups.map(([title, group, icon, checks]) => (
                                    <fieldset
                                        className="st-checks"
                                        data-group={group}
                                        hidden={group === 'space'}
                                    >
                                        <legend>
                                            <Glyph name={icon} size={21} />
                                            {t(title)}
                                        </legend>
                                        {checks.map((id) => (
                                            <label>
                                                <input
                                                    type="checkbox"
                                                    name="check"
                                                    defaultValue={id}
                                                />
                                                <span>{t(id)}</span>
                                            </label>
                                        ))}
                                    </fieldset>
                                ))}
                            </>
                        )}
                        <label className="st-notes">
                            {t('notes')}
                            <textarea
                                name="notes"
                                maxLength={280}
                                rows={3}
                                placeholder={t('placeholder')}
                                dir="auto"
                            ></textarea>
                        </label>
                    </form>

                    <aside className="st-result" aria-labelledby="st-plan">
                        <div className="st-summary">
                            <h2 id="st-plan" tabIndex={-1}>
                                {t(develop ? 'automation' : 'handover')}
                            </h2>
                            <div className="st-meter" role="status">
                                <span>
                                    {t(develop ? 'status' : 'percentage')}
                                </span>
                                <strong id="st-value">0</strong>
                            </div>
                            {!develop && (
                                <progress
                                    max="9"
                                    value="0"
                                    aria-label={t('percentage')}
                                ></progress>
                            )}
                            <p id="st-empty" hidden>
                                {t(develop ? 'empty' : 'ready')}
                            </p>
                            {!develop && <h3 id="st-open">{t('open')}</h3>}
                            <ol
                                id="st-items"
                                className={cx([{ compact: !develop }])}
                            ></ol>
                            <p className="st-small">{t('note')}</p>
                            <div className="st-actions">
                                <button
                                    className="btn"
                                    type="button"
                                    id="st-download"
                                    disabled
                                >
                                    <Glyph name="file" size={17} />
                                    {t('save')}
                                </button>
                                <button
                                    className="btn outline"
                                    type="button"
                                    id="st-print"
                                    disabled
                                >
                                    <Glyph name="print" size={18} />
                                    {t('print')}
                                </button>
                            </div>
                        </div>
                        <section className="st-support">
                            <details id="st-services">
                                <summary>
                                    <span>{t('optional')}</span>
                                    <Glyph name="down" size={18} />
                                </summary>
                                <p
                                    role="status"
                                    className="st-small"
                                    id="st-pending"
                                    hidden
                                >
                                    {t('pending')}
                                </p>
                                <p
                                    role="status"
                                    className="st-small"
                                    id="st-unavailable"
                                    hidden
                                >
                                    {t('unavailable')}
                                </p>
                                <div hidden id="st-offers">
                                    <p className="st-small">{t('customise')}</p>
                                    <div id="st-catalog"></div>
                                    <div
                                        className="st-total"
                                        role="status"
                                        hidden
                                    >
                                        <span>{t('total')}</span>
                                        <bdi id="st-total"></bdi>
                                    </div>
                                    <a
                                        className="text-link"
                                        id="st-quote"
                                        href={prefix + 'pricing/'}
                                    >
                                        {t('quote')}
                                    </a>
                                </div>
                            </details>
                            <div className="st-actions">
                                <button
                                    type="button"
                                    className="btn outline"
                                    id="st-brief"
                                    disabled
                                >
                                    <Glyph name="messages" size={17} />
                                    <span data-plan-alone>{t('brief')}</span>
                                    <span data-together hidden>
                                        {t('together')}
                                    </span>
                                </button>
                            </div>
                            <p className="st-small">{t('reviewBrief')}</p>
                            <p
                                className="st-small"
                                role="alert"
                                id="st-storage"
                                hidden
                            >
                                {t('storage')}
                            </p>
                        </section>
                        <a
                            className="text-link"
                            download
                            href={downloadRoute(
                                develop ? 'workflow-plan' : 'launch-check',
                                lang,
                            )}
                        >
                            <Glyph name="file" size={18} />
                            {t('blank')}
                        </a>
                        <a className="text-link" href={prefix + 'resources/'}>
                            <Glyph name="book" size={18} />
                            {t('more')}
                        </a>
                    </aside>
                    <div hidden>
                        {runtimePhrases.map((key) => (
                            <span data-st-phrase={key}>{t(key)}</span>
                        ))}
                    </div>
                    <section className="st-print-copy" translate="no">
                        <b>Elcomware</b>

                        <div></div>
                    </section>
                </div>
            </div>
        </SiteLayout>
    );
}
StageToolPage.layout = ownLayout;
