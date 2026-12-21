// Page titles and descriptions from the prototype's pages/[...path].astro.
import { editorial } from '../lib/editorial';
import type { Lang } from '../lib/model';

export function pageMeta(lang: Lang, path: string) {
    const t = (en: string, fr: string) => (lang === 'en' ? en : fr);
    const names: Record<string, string> = {
        '': t('Helping people work better', 'Aider chacun à mieux travailler'),
        page: t('Studio page', 'Page du studio'),
        pricing: t('Service planner', 'Sélection de services'),
        resources: t('Resource library', 'Bibliothèque de ressources'),
        develop: t('Workflow planner', 'Planificateur de processus'),
        deploy: t('Launch readiness check', 'Vérification avant lancement'),
        discover: t('Identity discovery', 'Diagnostic d’identité'),
        letterhead: t('Letterhead designer', 'Créateur de papier à en-tête'),
        careers: t('Careers', 'Carrières'),
        contact: t('Project brief', 'Demande de projet'),
        privacy: t('Privacy', 'Confidentialité'),
        services: 'Services',
        work: t('Our work', 'Nos projets'),
        insights: t('Studio journal', 'Journal du studio'),
        about: t('About', 'À propos'),
        products: t('Products', 'Produits'),
        sectors: t('Sectors', 'Secteurs'),
        '404': 'Page not found · Page introuvable',
    };
    const [section, slug] = path.split('/');
    const detail = ['work', 'services', 'insights'].includes(section)
        ? editorial[lang][section as 'work' | 'services' | 'insights'].find(
              (item) => item.id === slug,
          )
        : undefined;
    const title = detail?.title ?? names[path] ?? names['404'];
    const description =
        path === 'careers'
            ? t(
                  'Browse open positions at Elcomware, see how we hire and try a sample application.',
                  'Découvrez les postes ouverts chez Elcomware et notre processus de recrutement. Essayez une candidature de démonstration.',
              )
            : (detail?.intro ??
              t(
                  'Custom identity systems, software and ergonomic spaces for institutions.',
                  'Identités de marque, logiciels et espaces ergonomiques sur mesure pour les institutions.',
              ));

    return { title, description };
}
