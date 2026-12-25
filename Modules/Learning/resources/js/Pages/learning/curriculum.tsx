import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { ArrowLeft, ArrowRight, Search, GraduationCap } from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { DataTable } from '@/components/design-system/DataTable';
import { Segmented } from '@/components/design-system/charts';
import { Panel } from '@/components/design-system/Panel';
import { SplitPane } from '@/components/design-system/SplitPane';
import { Combobox } from '@/components/design-system/Controls';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { NewNode } from '../../Components/NewNode';
import { CurriculumTree } from '../../Components/CurriculumTree';
import { TranslationEditor } from '../../Components/TranslationEditor';
import { ReleaseDialog } from '../../Components/ReleaseDialog';
import { LocaleDialog } from '../../Components/LocaleDialog';
import { kindLabels, kindIcons, stateLabels } from '../../Components/labels';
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
    mediaLibrary: number | null;
    canPrepareMedia: boolean;
}) {
    const { t } = useT(),
        f = useFormat(),
        base = '/work/' + organization.slug + '/learning',
        path = base + '/curriculum';
    const [term, setTerm] = useState(search),
        [dirty, setDirty] = useState(false);
    const [view, setView] = useState<'grid' | 'list'>('grid');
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
        <main data-workspace="delivery" className="learning-workspace">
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
                        defaultSize={29}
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
                <>
                    <div className="learning-toolbar">
                        <Segmented
                            label={t('View')}
                            value={view}
                            onChange={(v) =>
                                setView(v === 'list' ? 'list' : 'grid')
                            }
                            items={[
                                { id: 'grid', label: t('Grid') },
                                { id: 'list', label: t('List') },
                            ]}
                        />
                        {view === 'grid' && (
                            <form
                                className="learning-inline"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    router.get(path, {
                                        search: term,
                                        locale,
                                        page: 1,
                                    });
                                }}
                            >
                                <input
                                    placeholder={t(
                                        'Search programmes and courses',
                                    )}
                                    aria-label={t(
                                        'Search programmes and courses',
                                    )}
                                    value={term}
                                    onChange={(e) => setTerm(e.target.value)}
                                />
                                <Button size="sm" type="submit">
                                    <Search size={16} />
                                    {t('Search')}
                                </Button>
                            </form>
                        )}
                        <span className="learning-spacer" />
                        <Combobox
                            label={t('Content language')}
                            options={languageOptions}
                            value={locale}
                            onChange={(code) =>
                                router.get(path, { locale: code, search })
                            }
                        />
                        <NewNode base={base} locale={locale} />
                    </div>
                    {view === 'list' ? (
                        <DataTable
                            rows={catalogue.rows}
                            id="learning-courses"
                            columns={[
                                {
                                    key: 'title',
                                    label: t('Title'),
                                    value: (row) =>
                                        row.title ?? row.source_title,
                                    sortable: false,
                                    render: (row) => (
                                        <button
                                            type="button"
                                            className="learning-link"
                                            onClick={() =>
                                                router.get(path, {
                                                    root: row.id,
                                                    locale,
                                                    search,
                                                })
                                            }
                                        >
                                            {row.title ??
                                                row.source_title ??
                                                t(kindLabels[row.kind])}
                                        </button>
                                    ),
                                },
                                {
                                    key: 'kind',
                                    label: t('Type'),
                                    value: (row) => t(kindLabels[row.kind]),
                                    sortable: false,
                                },
                                {
                                    key: 'state',
                                    label: t('Status'),
                                    value: (row) =>
                                        t(stateLabels[row.state ?? 'missing']),
                                    sortable: false,
                                },
                            ]}
                            serverState={{
                                total: catalogue.total,
                                page: catalogue.page,
                                perPage: 12,
                                search,
                            }}
                            pageSizes={[12]}
                            maxPageSize={12}
                            onQueryChange={(q) =>
                                router.get(
                                    path,
                                    { search: q.search, locale, page: q.page },
                                    {
                                        preserveState: true,
                                        preserveScroll: true,
                                    },
                                )
                            }
                            empty={t('No programmes or courses')}
                        />
                    ) : catalogue.rows.length === 0 ? (
                        <Panel title={t('No programmes or courses')}>
                            <p>
                                {t(
                                    'Create your first programme or standalone course.',
                                )}
                            </p>
                        </Panel>
                    ) : (
                        <div className="learning-catalogue">
                            {catalogue.rows.map((row) => {
                                const Icon =
                                    kindIcons[row.kind] ?? GraduationCap;
                                return (
                                    <Panel
                                        key={row.id}
                                        title={
                                            <span className="learning-card-title">
                                                <span className="v-icon-tile">
                                                    <Icon size={19} />
                                                </span>
                                                {row.title ??
                                                    row.source_title ??
                                                    t(kindLabels[row.kind])}
                                            </span>
                                        }
                                        description={t(kindLabels[row.kind])}
                                        footer={
                                            <Button
                                                variant="ghost"
                                                onClick={() =>
                                                    router.get(path, {
                                                        root: row.id,
                                                        locale,
                                                        search,
                                                    })
                                                }
                                            >
                                                {t('Open curriculum')}{' '}
                                                <ArrowRight size={15} />
                                            </Button>
                                        }
                                    >
                                        <span>
                                            {t(
                                                stateLabels[
                                                    row.state ?? 'missing'
                                                ],
                                            )}
                                        </span>
                                    </Panel>
                                );
                            })}
                        </div>
                    )}
                    {view === 'grid' && (
                        <div className="learning-toolbar">
                            <span>
                                {t('Page')} {f.number(catalogue.page)} /{' '}
                                {f.number(catalogue.lastPage)}
                            </span>
                            <span className="learning-spacer" />
                            <Button
                                size="sm"
                                disabled={catalogue.page <= 1}
                                onClick={() =>
                                    router.get(path, {
                                        page: catalogue.page - 1,
                                        search,
                                        locale,
                                    })
                                }
                            >
                                {t('Previous')}
                            </Button>
                            <Button
                                size="sm"
                                disabled={catalogue.page >= catalogue.lastPage}
                                onClick={() =>
                                    router.get(path, {
                                        page: catalogue.page + 1,
                                        search,
                                        locale,
                                    })
                                }
                            >
                                {t('Next')}
                            </Button>
                        </div>
                    )}
                </>
            )}
        </main>
    );
}
