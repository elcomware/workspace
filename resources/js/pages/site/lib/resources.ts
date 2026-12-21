import { downloadRoute, siteDownload } from '@/lib/media-slots';

export const downloads = [
    {
        id: 'letterhead-guide',
        format: 'pdf',
        icon: 'booklet',
        en: {
            marker: 'Publication',
            title: 'How to design a letterhead',
            text: 'See where to place the logo and contact details, then check a sample letter against the print checklist before sharing it with colleagues.',
            action: 'Download guide',
        },
        fr: {
            marker: 'Publication',
            title: 'Concevoir un papier à en-tête',
            text: 'Découvrez où placer le logo et les coordonnées, puis vérifiez un courrier type à l’aide de la liste de contrôle avant de le diffuser à votre équipe.',
            action: 'Télécharger le guide',
        },
    },
    {
        id: 'letterhead',
        format: 'docx',
        icon: 'file',
        en: {
            marker: 'Editable template',
            title: 'Letterhead',
            text: 'Adapt the A4 layout in Word. Replace the sample fields, add your logo and save a master copy for the team.',
            action: 'Download letterhead',
        },
        fr: {
            marker: 'Modèle modifiable',
            title: 'Papier à en-tête',
            text: 'Personnalisez le modèle A4 dans Word. Remplacez les champs, ajoutez votre logo et conservez un exemplaire de référence pour votre équipe.',
            action: 'Télécharger le modèle',
        },
    },
    {
        id: 'identity-profile',
        format: 'docx',
        icon: 'compass',
        en: {
            marker: 'Editable worksheet',
            title: 'Organisation identity profile',
            text: 'Write down who you serve, what you do for them and how you want to sound. Ask two colleagues to compare their answers.',
            action: 'Download worksheet',
        },
        fr: {
            marker: 'Fiche modifiable',
            title: 'Fiche d’identité de votre organisation',
            text: 'Précisez à qui vous vous adressez, les services que vous rendez et le ton que vous souhaitez adopter. Invitez deux collègues à comparer leurs réponses.',
            action: 'Télécharger la fiche',
        },
    },
    {
        id: 'workflow-plan',
        format: 'pdf',
        icon: 'layers',
        en: {
            marker: 'Fillable worksheet',
            title: 'Workflow map',
            text: 'Map each step, who handles it and where work stalls. Choose one change to test.',
            action: 'Download worksheet',
        },
        fr: {
            marker: 'Fiche à remplir',
            title: 'Cartographie des processus',
            text: 'Notez les étapes, les responsables et les points de blocage. Choisissez une amélioration à tester.',
            action: 'Télécharger la fiche',
        },
    },
    {
        id: 'launch-check',
        format: 'pdf',
        icon: 'rocket',
        en: {
            marker: 'Fillable worksheet',
            title: 'Launch checklist',
            text: 'Check the handover with your team. Assign each outstanding task and agree when to launch.',
            action: 'Download checklist',
        },
        fr: {
            marker: 'Fiche à remplir',
            title: 'Liste de contrôle du lancement',
            text: 'Vérifiez les préparatifs avec votre équipe. Attribuez les tâches restantes et convenez d’une date de lancement.',
            action: 'Télécharger la liste',
        },
    },
] as const;

type Download = (typeof downloads)[number];
export const downloadPath = (item: Download, lang: string, preview = false) =>
    preview
        ? (siteDownload(item.id, lang)?.preview ?? '')
        : downloadRoute(item.id, lang);

// Only these hand-authored multilingual files have counterparts. Keep other URLs
// unchanged, even when an editor has attached a similarly named external file.
export function localDownload(
    path: string,
    language: string,
    fallback: 'en' | 'fr',
) {
    const lang = language.split('-')[0].toLowerCase();
    const target = ['ar', 'en', 'fr'].includes(lang) ? lang : fallback;
    // Content stores either the slot address or the older /downloads/ file name as the identity of a download.
    const asset =
        /^\/media\/slot\/site\.download\.([a-z-]+)\.(?:en|fr|ar)(\.preview)?$/.exec(
            path,
        ) ??
        /^\/downloads\/([a-z-]+)-(?:en|fr|ar)\.(?:docx|pdf|(jpg))$/.exec(path);
    if (asset) {
        const file = downloads.find(({ id }) => id === asset[1]);
        if (file) return downloadPath(file, target, Boolean(asset[2]));
    }
    return path;
}
