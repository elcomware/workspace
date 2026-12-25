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

export type Download = (typeof downloads)[number];
/** The slot address stored in page content; the public site resolves it to the published file. */
export const downloadPath = (item: Download, lang: string, preview = false) =>
    '/media/slot/site.download.' +
    item.id +
    '.' +
    lang +
    (preview ? '.preview' : '');

/** Resolve only known published library slots, never authoring preview slots. */
export function libraryDownload(address: string): Download | undefined {
    const match =
        /^\/media\/slot\/site\.download\.([a-z0-9-]+)\.(en|fr|ar)$/.exec(
            address.trim(),
        );
    return match ? downloads.find((item) => item.id === match[1]) : undefined;
}

export function isPageDownloadAddress(address: string): boolean {
    const value = address.trim();
    return (
        Boolean(libraryDownload(value)) ||
        /^https:\/\//i.test(value) ||
        /^\/downloads\/[a-z0-9-]+\.(?:pdf|docx)$/i.test(value)
    );
}
