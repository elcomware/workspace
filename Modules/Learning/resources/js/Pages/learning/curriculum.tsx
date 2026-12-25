import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { ArrowLeft, ArrowRight, GraduationCap } from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { SplitPane } from '@/components/design-system/SplitPane';
import { Combobox } from '@/components/design-system/Controls';
import { useT } from '@/lib/i18n';
import { LearningArtwork } from '@/components/design-system/LearningArtwork';
import '@Modules/Learning/resources/css/learning-author.css';
import { LearningCatalogueView } from '../../Components/LearningCatalogueView';
import { CurriculumTree } from '../../Components/CurriculumTree';
import { TranslationEditor } from '../../Components/TranslationEditor';
import { ReleaseDialog } from '../../Components/ReleaseDialog';
import { LocaleDialog } from '../../Components/LocaleDialog';
import type {
    Catalogue,
    Node,
    Organization,
    Selected,
} from '../../Components/types';
import '@Modules/Learning/resources/css/learning.css';

export default function Curriculum({
    organization,
    locale,
    search,
    catalogue,
    root,
    selected,
    tree,
    locales,
    releaseRevision,
    rootInfo,
    mediaLibrary,
    canPrepareMedia,
}: {
    organization: Organization;
    locale: string;
    search: string;
    catalogue: Catalogue;
    root: number | null;
    selected: Selected | null;
    tree: Node[];
    locales: string[];
    releaseRevision: number;
    rootInfo: {
        title: string | null;
        kind: string;
        modules: number;
        lessons: number;
        coverUrl: string | null;
    } | null;
    mediaLibrary: number | null;
    canPrepareMedia: boolean;
}) {
    const { t } = useT(),
        base = '/work/' + organization.slug + '/learning',
        path = base + '/curriculum';
    const [dirty, setDirty] = useState(false);
    const visit = (node?: number, lang = locale) => {
        router.get(
            path,
            {
                ...(root ? { root } : {}),
                ...(node ? { node } : {}),
                locale: lang,
                search,
            },
            { preserveScroll: true },
        );
    };
    const languageOptions = locales.map((code) => ({
        value: code,
        label:
            code === 'en'
                ? t('English')
                : code === 'fr'
                  ? t('French')
                  : code.toUpperCase(),
    }));
    return (
        <main
            data-workspace="delivery"
            className={
                'learning-workspace' +
                (root ? ' learning-author-workspace' : '')
            }
        >
            <Head title={t('Programmes & courses')} />
            {root && selected ? (
                <>
                    <div className="learning-toolbar">
                        <Button
                            variant="ghost"
                            onClick={() => router.get(path, { locale, search })}
                        >
                            <ArrowLeft size={16} />
                            {t('Programmes & courses')}
                        </Button>
                        {rootInfo && (
                            <div className="learning-author-heading">
                                <LearningArtwork
                                    className="learning-author-root-cover"
                                    url={rootInfo.coverUrl}
                                    icon={GraduationCap}
                                />
                                <span>
                                    <strong>
                                        {rootInfo.title ??
                                            t('Programmes & courses')}
                                    </strong>
                                    <small>
                                        {rootInfo.modules} {t('Modules')} ·{' '}
                                        {rootInfo.lessons} {t('Lessons')} ·{' '}
                                        {releaseRevision > 0
                                            ? t('Published')
                                            : t('Draft')}
                                    </small>
                                </span>
                            </div>
                        )}
                        <span className="learning-spacer" />
                        <Combobox
                            label={t('Content language')}
                            options={languageOptions}
                            value={locale}
                            onChange={(code) => visit(selected.id, code)}
                        />
                        <LocaleDialog
                            choose={(code) => visit(selected.id, code)}
                        />
                        {releaseRevision > 0 && (
                            <Link
                                href={base + '/offerings?root=' + root}
                                className="learning-link"
                            >
                                {t('Create offering')} <ArrowRight size={15} />
                            </Link>
                        )}
                        {releaseRevision > 0 && selected?.kind === 'lesson' && (
                            <Link
                                className="learning-link"
                                href={
                                    base +
                                    '/assessments?root=' +
                                    root +
                                    '&lesson=' +
                                    selected.id
                                }
                            >
                                {t('Assessments')} <ArrowRight size={15} />
                            </Link>
                        )}
                        <ReleaseDialog
                            key={root + ':' + releaseRevision + ':' + locale}
                            base={base}
                            root={root}
                            revision={releaseRevision}
                            locales={locales}
                            locale={locale}
                            disabled={dirty}
                        />
                    </div>
                    <SplitPane
                        id="learning-curriculum"
                        defaultSize={25}
                        collapsibleStart
                        startLabel={t('Course structure')}
                        endLabel={t('Content')}
                        start={
                            <CurriculumTree
                                rows={tree}
                                selected={selected}
                                choose={(node) => visit(node)}
                                base={base}
                                locale={locale}
                                dirty={dirty}
                            />
                        }
                        end={
                            <TranslationEditor
                                key={
                                    selected.id +
                                    ':' +
                                    locale +
                                    ':' +
                                    (selected.translation?.revision ?? 0) +
                                    ':' +
                                    selected.translation?.state
                                }
                                selected={selected}
                                rootCover={rootInfo?.coverUrl ?? null}
                                locale={locale}
                                locales={locales}
                                base={base}
                                onDirtyChange={setDirty}
                                mediaLibrary={mediaLibrary}
                                canPrepareMedia={canPrepareMedia}
                            />
                        }
                    />
                </>
            ) : (
                <LearningCatalogueView
                    base={base}
                    locale={locale}
                    search={search}
                    catalogue={catalogue}
                />
            )}
        </main>
    );
}
