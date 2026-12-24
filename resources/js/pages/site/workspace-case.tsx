import { useT } from '@/lib/i18n';
import {
    SiteLayout,
    ownLayout,
    type SitePageProps,
} from './components/SiteLayout';
import { ShortHero } from './components/ShortHero';
import { WorkspaceProof } from './components/WorkspaceProof';
import '@styles/site/interior.css';

export default function WorkspaceCase({ lang, path, contact }: SitePageProps) {
    const { t } = useT();
    const title = t('A bilingual publishing desk');
    return (
        <SiteLayout
            lang={lang}
            path={path}
            contact={contact}
            title={title}
            description={t(
                'A real first-party project: see the bilingual publishing editor before and after a verified interface update.',
            )}
        >
            <div className="wrap inside work-proof">
                <ShortHero
                    icon="monitor"
                    eyebrow={t('Our own product')}
                    title={title}
                    description={t(
                        'We built a shared content editor for publishing website pages and preparing service offers. The goal is to let people edit in their working language while previewing content in another.',
                    )}
                />
                <WorkspaceProof />
                <div className="case-links">
                    <a className="text-link" href={'/' + lang + '/work/'}>
                        {t('Back to our work')}
                    </a>
                    <a
                        className="btn"
                        href={'/' + lang + '/contact/?service=technology'}
                    >
                        {t('Discuss your own project')}
                    </a>
                </div>
            </div>
        </SiteLayout>
    );
}
WorkspaceCase.layout = ownLayout;
