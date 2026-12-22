// Public marketing titles and descriptions for canonical routes.
import { editorial } from '../lib/editorial';
import type { Lang } from '../lib/model';

export function pageMeta(lang: Lang, path: string) {
    const t = (en: string, fr: string) => (lang === 'en' ? en : fr);
    const names: Record<string, string> = {
        '': t('Helping people work better', 'Aider chacun à mieux travailler'),
        page: t('Studio page', 'Page du studio'),
        concepts: t('Website design concepts', 'Concepts de sites web'),
        'concepts/studio': t(
            'Studio website concept',
            'Concept de site studio',
        ),
        'concepts/work': t(
            'Portfolio website concept',
            'Concept de site portfolio',
        ),
        'concepts/institution': t(
            'Institution website concept',
            'Concept de site institutionnel',
        ),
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
        work: t('Design concepts', 'Concepts de design'),
        insights: t('Studio journal', 'Journal du studio'),
        about: t('About', 'À propos'),
        products: t('Products', 'Produits'),
        sectors: t('Sectors', 'Secteurs'),
        '404': t('Page not found', 'Page introuvable'),
    };
    const descriptions: Record<string, string> = {
        '': t(
            'Elcomware designs customised brand identities, digital workflows and ergonomic spaces to help institutions and their people work better.',
            'Elcomware conçoit des identités, des outils numériques et des espaces ergonomiques sur mesure pour aider les institutions à mieux travailler.',
        ),
        page: t(
            'Explore a published page from the Elcomware studio.',
            'Découvrez une page publiée par le studio Elcomware.',
        ),
        concepts: t(
            'Explore different website design approaches, from a studio introduction to a project-led portfolio or institutional experience.',
            'Explorez plusieurs approches de conception web : présentation du studio, portfolio de projets ou expérience institutionnelle.',
        ),
        'concepts/studio': t(
            'A people-first website concept highlighting brand identity, digital tools and working environments.',
            'Un concept de site centré sur les personnes, l’identité, les outils numériques et les espaces de travail.',
        ),
        'concepts/work': t(
            'A portfolio-led website concept showing design approaches through illustrative examples.',
            'Un concept de site portfolio qui présente les démarches de conception à travers des exemples.',
        ),
        'concepts/institution': t(
            'A website concept for institutions planning a launch or improving the way their teams work.',
            'Un concept de site pour les institutions qui préparent un lancement ou améliorent le travail de leurs équipes.',
        ),
        pricing: t(
            'Explore service offers and assemble a project brief based on the published catalogue.',
            'Explorez les prestations et préparez une demande de projet à partir du catalogue publié.',
        ),
        resources: t(
            'Find practical resources and tools for clarifying needs, planning workflows and preparing a launch.',
            'Retrouvez des ressources et outils pour préciser les besoins, organiser les processus et préparer un lancement.',
        ),
        discover: t(
            'Clarify your identity, audience and communication needs before commissioning design work.',
            'Précisez votre identité, vos publics et vos besoins de communication avant de lancer un projet de design.',
        ),
        develop: t(
            'Map a working process, identify its handoffs and plan the tools your team needs.',
            'Cartographiez un processus, identifiez les étapes de transmission et préparez les outils nécessaires à votre équipe.',
        ),
        deploy: t(
            'Check what your team needs to prepare, test and hand over a new solution before launch.',
            'Vérifiez les préparatifs, les essais et la passation nécessaires avant le lancement d’une solution.',
        ),
        letterhead: t(
            'Prepare a sample letterhead layout around your organisation’s visual identity.',
            'Préparez une maquette de papier à en-tête adaptée à l’identité de votre organisation.',
        ),
        careers: t(
            'Browse open positions at Elcomware and discover our recruitment process.',
            'Découvrez nos offres d’emploi et les étapes du recrutement.',
        ),
        contact: t(
            'Tell Elcomware about your organisation, your goals and the project you would like to explore.',
            'Présentez à Elcomware votre organisation, vos objectifs et le projet que vous souhaitez étudier.',
        ),
        privacy: t(
            'Understand how project enquiries and downloaded copies are handled on the Elcomware website.',
            'Découvrez comment le site Elcomware traite les demandes de projet et les copies téléchargées.',
        ),
        services: t(
            'Discover Elcomware’s three connected areas: brand identity, custom digital workflows and ergonomic environments.',
            'Découvrez les trois domaines complémentaires d’Elcomware : identité, outils numériques sur mesure et espaces ergonomiques.',
        ),
        work: t(
            'Explore illustrative design studies for a school, library, grants team and reception environment.',
            'Explorez des concepts de design pour une école, une bibliothèque, une équipe de subventions et un espace d’accueil.',
        ),
        insights: t(
            'Read practical studio articles about brand consistency, digital handoffs and shared working spaces.',
            'Lisez les articles pratiques du studio sur la cohérence de marque, les transmissions numériques et les espaces partagés.',
        ),
        about: t(
            'Learn how the Elcomware studio in Lomé brings design, software engineering and ergonomics together.',
            'Découvrez comment le studio Elcomware à Lomé réunit design, ingénierie logicielle et ergonomie.',
        ),
        products: t(
            'Explore the website and book design tools currently in development at the Elcomware studio.',
            'Explorez les outils de création de sites et de livres en développement au studio Elcomware.',
        ),
        sectors: t(
            'See how working environments, institutional needs and daily processes shape our design approach.',
            'Voyez comment les espaces, les besoins des institutions et les processus du quotidien orientent notre démarche.',
        ),
        '404': t(
            'This page could not be found. Return to the Elcomware website.',
            'Cette page est introuvable. Retournez sur le site Elcomware.',
        ),
    };
    const [section, slug] = path.split('/');
    const detail = ['work', 'services', 'insights'].includes(section)
        ? editorial[lang][section as 'work' | 'services' | 'insights'].find(
              (item) => item.id === slug,
          )
        : undefined;
    const title = detail?.title ?? names[path] ?? names['404'];
    const description =
        detail?.intro ?? descriptions[path] ?? descriptions['404'];

    return { title, description };
}
