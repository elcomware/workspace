export type ServiceId = 'identity' | 'technology' | 'environment';

export interface Service {
    id: ServiceId;
    title: string;
    intro: string;
    problem: string;
    deliverables: [string, string, string];
    handover: string;
}

export interface Work {
    id: 'school' | 'library' | 'ngo' | 'reception';
    service: ServiceId;
    title: string;
    sector: string;
    intro: string;
    challenge: string;
    approach: string;
    details: [string, string, string];
    test: string;
}

export interface Insight {
    id: 'brand-guide' | 'handoffs' | 'shared-desk';
    title: string;
    intro: string;
    sections: { heading: string; body: string }[];
}

interface Collection {
    services: Service[];
    work: Work[];
    insights: Insight[];
}

export const editorial = {
    en: {
        services: [
            {
                id: 'identity',
                title: 'Brand & identity',
                intro: 'Give your team the words, logo and everyday documents to explain what you do and who you serve.',
                problem:
                    'Ask three colleagues to describe your organisation. If their answers sound like three different organisations, we sit down with your team and the people you serve to find what they have in common.',
                deliverables: [
                    'A statement of purpose grounded in the work your team actually does',
                    'A shared way to introduce your services to staff, partners and the public',
                    'A visual language for your logo, colours, typography and everyday documents',
                ],
                handover:
                    'Together we try the new identity on a live task, such as preparing a letter or explaining a service. Your team takes away the approved language, design files and guidance for the work you selected.',
            },
            {
                id: 'technology',
                title: 'Websites, software & spaces',
                intro: 'Make a website easier to use, replace a manual task with software or redesign a shared workspace.',
                problem:
                    'A family completes a form online. A receptionist types it again. We follow that request from the screen to the front desk, then design the parts that need to change.',
                deliverables: [
                    'An editable website organised around visitors’ questions and next steps',
                    'A digital workflow with clear responsibilities and access for each role',
                    'A measured room plan and equipment choices suited to people of different ages and abilities',
                ],
                handover:
                    'Your staff try a working version before sign-off. Depending on the brief, you receive the website, application code or measured plans, along with instructions for the people who will maintain them.',
            },
            {
                id: 'environment',
                title: 'Installation & training',
                intro: 'Already have a system or equipment? We can handle the launch, set it up on site or train your staff.',
                problem:
                    'Who opens the office on Monday, restores access if someone is locked out or adjusts the equipment between shifts? We rehearse an ordinary working day and agree who handles each step.',
                deliverables: [
                    'A launch sequence with data checks, named owners and a fallback plan',
                    'Installed equipment checked in place with staff and visitors',
                    'Practical training, a handover record and an agreed support period',
                ],
                handover:
                    'Your team completes a real task independently. We agree which remaining issues need attention, who will resolve them and how to contact support.',
            },
        ],
        work: [
            {
                id: 'school',
                service: 'identity',
                title: 'A school admissions kit',
                sector: 'Education',
                intro: 'A bilingual concept that gives families the same clear next step on a phone, in a printed pack or at the school office.',
                challenge:
                    'The admissions team needs to update dates and document requirements each term. Families may receive a forwarded screenshot long after the original letter was sent.',
                approach:
                    'Use a common heading for the school year and entry level. Put the deadline, documents and admissions contact in the same order across every format.',
                details: [
                    'An English and French checklist that fits on one printed page',
                    'A mobile invitation with the school year and deadline visible together',
                    'An editable letter with a dedicated field for the next appointment',
                ],
                test: 'Ask a parent to identify the deadline and the documents to bring, then ask a staff member to prepare the next term’s pack without design help.',
            },
            {
                id: 'library',
                service: 'technology',
                title: 'A library open on any screen',
                sector: 'Public libraries',
                intro: 'A mobile website concept for families who need branch hours, directions and a place at a reading session.',
                challenge:
                    'A parent who sees a poster on a Friday evening needs to know whether the right branch opens on Saturday, accepts children of that age and still has places.',
                approach:
                    'Put opening hours beside the branch name. Give each session its own page with the age range, remaining places and a short reservation form.',
                details: [
                    'A branch page with today’s opening hours and accessible entrances',
                    'A calendar filtered by age, location and date',
                    'An editor view where staff can change a session or close bookings',
                ],
                test: 'Ask a parent on a phone to find a Saturday session for a seven-year-old. Then ask library staff to cancel the session and check that the update is visible everywhere.',
            },
            {
                id: 'ngo',
                service: 'technology',
                title: 'From application to review',
                sector: 'Nonprofits',
                intro: 'A proposed application portal for an NGO that runs calls for grants in English and French.',
                challenge:
                    'Applicants need to know their files arrived. A small programme team needs to see which submissions still require a reviewer, without circulating attachments by email.',
                approach:
                    'Give each application a reference and a clear status. Separate completeness checks from assessment so reviewers only see submissions assigned to them.',
                details: [
                    'A short eligibility check before applicants prepare supporting files',
                    'A submission receipt with a reference and the next expected update',
                    'A staff queue for incomplete, unassigned and reviewed applications',
                ],
                test: 'Use fictional applications to test a missing file, an interrupted upload and a reviewer reassignment. Check that the former reviewer loses access.',
            },
            {
                id: 'reception',
                service: 'environment',
                title: 'One counter, two shifts',
                sector: 'Visitor services',
                intro: 'A reception desk concept for a shared team that needs to greet visitors, check appointments and handle documents.',
                challenge:
                    'Staff change shifts at the same desk. A wide monitor can block eye contact, and the next visitor in line may see a private document on the counter.',
                approach:
                    'Mark out the counter at full scale. Separate the visitor writing surface from the staff work area and test the position of each device before purchase.',
                details: [
                    'A visitor writing surface with a clear approach for seated users',
                    'An adjustable screen positioned away from the queue',
                    'A shared printer and document tray within reach of both shifts',
                ],
                test: 'Invite staff from each shift and a seated visitor to rehearse a check-in. Observe where people reach, turn or lose sight of each other.',
            },
        ],
        insights: [
            {
                id: 'brand-guide',
                title: 'Can your team use the brand guide?',
                intro: 'A routine letter can tell you whether the identity system works on an ordinary working day.',
                sections: [
                    {
                        heading: 'Start with the last letter sent',
                        body: 'Find a notice that went to families, donors or partners. Ask the author where they found the template and how they knew it was current. The answer tells you where to put the master file.',
                    },
                    {
                        heading: 'Change the difficult parts',
                        body: 'Try a longer recipient name, a French subject line and a second page. Watch the spacing around the logo and signature. Build a second layout into the template if staff regularly have to shrink the text.',
                    },
                    {
                        heading: 'Hand it to a colleague',
                        body: 'Ask someone outside communications to prepare a fresh notice and export a PDF. Write down the first question they ask. Add that answer beside the template, then repeat the exercise.',
                    },
                ],
            },
            {
                id: 'handoffs',
                title: 'Where does an enquiry get stuck?',
                intro: 'Follow a single request through your team before choosing what to automate.',
                sections: [
                    {
                        heading: 'Trace the route',
                        body: 'Pick a recent enquiry and remove identifying details. On one sheet, record when it arrived, who saw it, where they entered the details and when the sender received a useful reply.',
                    },
                    {
                        heading: 'Look for waiting time',
                        body: 'Circle the points where the request sat untouched. If a shared inbox leaves everyone assuming a colleague has replied, give each enquiry a named owner and a next action.',
                    },
                    {
                        heading: 'Test a day of absence',
                        body: 'Imagine the owner is away tomorrow. Can a colleague find the last message and see what was promised? Try a handover with a sample request before automating reminders.',
                    },
                ],
            },
            {
                id: 'shared-desk',
                title: 'Try the desk before you buy it',
                intro: 'Masking tape, a spare table and a few minutes with each shift can reveal problems a floor plan misses.',
                sections: [
                    {
                        heading: 'Mark out the footprint',
                        body: 'Use tape to mark the proposed furniture on the floor. Include the space taken by an open drawer, a chair pulled back and a visitor waiting with a bag.',
                    },
                    {
                        heading: 'Rehearse a real task',
                        body: 'Place the screen, keyboard and a box the size of the printer on the table. Ask each person to greet a visitor, check a booking and pass over a document. Note every awkward turn.',
                    },
                    {
                        heading: 'Change one thing and repeat',
                        body: 'Move the printer or change the screen position and run the same task again. Record the preferred arrangement and the adjustments each shift needs. Use those notes when comparing supplier quotes.',
                    },
                ],
            },
        ],
    },
    fr: {
        services: [
            {
                id: 'identity',
                title: 'Marque et identité',
                intro: 'Donnez à votre équipe les mots, le logo et les documents pour présenter votre travail et les personnes que vous accompagnez.',
                problem:
                    'Demandez à trois collègues de présenter votre organisation. Si leurs réponses semblent décrire trois structures différentes, nous écoutons votre équipe et vos publics pour trouver ce qui les réunit.',
                deliverables: [
                    'Une raison d’être ancrée dans le travail quotidien de votre équipe',
                    'Des mots communs pour présenter vos services au personnel, aux partenaires et au public',
                    'Une identité visuelle pour votre logo, vos couleurs, vos polices et vos documents courants',
                ],
                handover:
                    'Nous testons ensemble la nouvelle identité sur un cas concret, par exemple un courrier ou la présentation d’un service. Votre équipe reçoit les textes, les fichiers et les consignes correspondant à la prestation choisie.',
            },
            {
                id: 'technology',
                title: 'Sites, logiciels et espaces',
                intro: 'Simplifiez la navigation sur votre site, automatisez une tâche ou repensez un espace de travail partagé.',
                problem:
                    'Une famille remplit un formulaire en ligne. À l’accueil, un collègue saisit les mêmes informations. Nous suivons la demande de l’écran au comptoir pour concevoir ce qui doit changer.',
                deliverables: [
                    'Un site modifiable qui répond aux questions des visiteurs et facilite leurs démarches',
                    'Un circuit numérique avec des responsabilités et des droits d’accès adaptés à chaque rôle',
                    'Un plan coté et des équipements adaptés à des personnes d’âges et de capacités différents',
                ],
                handover:
                    'Votre équipe essaie une version fonctionnelle avant validation. Selon le projet, vous recevez le site, le code de l’application ou les plans cotés, avec les consignes d’entretien et de mise à jour.',
            },
            {
                id: 'environment',
                title: 'Installation et formation',
                intro: 'Vous avez déjà un logiciel ou du matériel ? Nous pouvons assurer la mise en service, l’installation sur place ou la formation du personnel.',
                problem:
                    'Qui ouvre le bureau lundi, rétablit un accès bloqué ou ajuste les équipements entre deux équipes ? Nous simulons une journée habituelle pour attribuer chaque responsabilité.',
                deliverables: [
                    'Un calendrier de lancement avec contrôle des données, responsables et solution de repli',
                    'Un équipement installé et vérifié sur place avec le personnel et les visiteurs',
                    'Une formation pratique, un dossier de passation et une période d’assistance convenue',
                ],
                handover:
                    'Votre équipe réalise une tâche réelle en autonomie. Nous identifions les questions en suspens, les personnes qui les traiteront et les moyens de joindre l’assistance.',
            },
        ],
        work: [
            {
                id: 'school',
                service: 'identity',
                title: 'Un dossier d’admission scolaire',
                sector: 'Éducation',
                intro: 'Un projet de supports bilingues pour guider les familles sur téléphone, sur papier et au secrétariat de l’école.',
                challenge:
                    'Le service des admissions actualise régulièrement les dates et les pièces à fournir. Une capture d’écran peut encore circuler entre parents des semaines après l’envoi du courrier.',
                approach:
                    'Faire figurer l’année scolaire et la classe demandée dans un en-tête commun. Présenter la date limite, les pièces à fournir et le contact dans le même ordre sur chaque support.',
                details: [
                    'Une liste des pièces à fournir en français et en anglais, sur une page par langue',
                    'Une invitation lisible sur téléphone qui présente ensemble l’année scolaire et la date limite',
                    'Un courrier modifiable avec un emplacement pour le prochain rendez-vous',
                ],
                test: 'Demander à un parent de retrouver la date limite et les pièces à apporter, puis à un membre du personnel de préparer le prochain dossier sans aide graphique.',
            },
            {
                id: 'library',
                service: 'technology',
                title: 'Une bibliothèque à portée de main',
                sector: 'Bibliothèques',
                intro: 'Un projet de site mobile pour trouver les horaires, préparer sa visite et réserver une place à un atelier de lecture.',
                challenge:
                    'Un parent découvre une affiche le vendredi soir. Il veut savoir si la bonne bibliothèque ouvre le samedi, accueille son enfant et dispose encore de places.',
                approach:
                    'Afficher les horaires à côté du nom de la bibliothèque. Consacrer une page à chaque atelier avec la tranche d’âge, les places restantes et un formulaire de réservation court.',
                details: [
                    'Une page par établissement avec les horaires du jour et les entrées accessibles',
                    'Un agenda par âge, lieu et date',
                    'Un espace où le personnel peut modifier un atelier ou fermer les inscriptions',
                ],
                test: 'Demander à un parent de trouver sur son téléphone un atelier du samedi pour un enfant de sept ans. Faire annuler la séance par le personnel et vérifier que la mise à jour apparaît partout.',
            },
            {
                id: 'ngo',
                service: 'technology',
                title: 'Du dépôt à l’évaluation',
                sector: 'ONG',
                intro: 'Un projet de portail pour une ONG qui lance des appels à projets en français et en anglais.',
                challenge:
                    'Les candidats veulent savoir si leurs fichiers sont arrivés. L’équipe doit repérer les dossiers en attente d’attribution tout en évitant de faire circuler les pièces jointes par courriel.',
                approach:
                    'Attribuer une référence et un statut à chaque dossier. Distinguer la vérification des pièces de l’évaluation et limiter l’accès de chaque évaluateur aux dossiers qui lui sont confiés.',
                details: [
                    'Une vérification rapide des critères d’éligibilité avant la préparation des pièces',
                    'Un accusé de réception indiquant la référence et la date prévue des prochaines nouvelles',
                    'Une vue des dossiers incomplets, à attribuer ou déjà évalués',
                ],
                test: 'Simuler une pièce manquante, un envoi interrompu et un changement d’évaluateur avec des dossiers fictifs. Vérifier que le premier évaluateur perd son accès.',
            },
            {
                id: 'reception',
                service: 'environment',
                title: 'Un comptoir pour deux équipes',
                sector: 'Accueil du public',
                intro: 'Un projet de poste d’accueil partagé pour recevoir les visiteurs, vérifier les rendez-vous et échanger des documents.',
                challenge:
                    'Deux équipes se relaient au même poste. Un grand écran peut masquer le visage du visiteur et les personnes dans la file risquent de voir un document confidentiel posé sur le comptoir.',
                approach:
                    'Reproduire le comptoir à taille réelle. Séparer la surface où le visiteur écrit du plan de travail du personnel et tester la place de chaque appareil avant l’achat.',
                details: [
                    'Une tablette où une personne assise peut s’installer pour écrire',
                    'Un écran réglable orienté à l’abri des regards dans la file',
                    'Une imprimante et un bac à documents à portée de main pour les deux équipes',
                ],
                test: 'Simuler un accueil avec les deux équipes et une personne assise. Observer les gestes qui obligent à se pencher, à se tourner ou à perdre le contact visuel.',
            },
        ],
        insights: [
            {
                id: 'brand-guide',
                title: 'Votre charte graphique sert-elle au quotidien ?',
                intro: 'Un simple courrier permet de vérifier si vos équipes peuvent appliquer la charte dans leur travail courant.',
                sections: [
                    {
                        heading: 'Reprenez le dernier courrier envoyé',
                        body: 'Choisissez une note destinée aux familles, aux donateurs ou aux partenaires. Demandez à la personne qui l’a rédigée où elle a trouvé le modèle et comment elle a vérifié sa version. Sa réponse vous aidera à choisir où ranger le fichier de référence.',
                    },
                    {
                        heading: 'Testez les cas difficiles',
                        body: 'Essayez un nom plus long, un objet sur deux lignes et une deuxième page. Observez les espaces autour du logo et de la signature. Si le personnel réduit souvent la taille du texte, prévoyez une seconde mise en page.',
                    },
                    {
                        heading: 'Confiez le modèle à un collègue',
                        body: 'Demandez à une personne extérieure au service communication de créer une note et de l’exporter en PDF. Relevez sa première question. Placez la réponse à côté du modèle et recommencez le test.',
                    },
                ],
            },
            {
                id: 'handoffs',
                title: 'Où les demandes restent-elles en attente ?',
                intro: 'Avant de choisir les tâches à automatiser, suivez le parcours d’une demande au sein de votre équipe.',
                sections: [
                    {
                        heading: 'Retracez le parcours',
                        body: 'Choisissez une demande récente et retirez les renseignements personnels. Sur une feuille, notez l’heure d’arrivée, le premier destinataire, l’endroit où il a saisi les informations et le moment où l’expéditeur a reçu une réponse utile.',
                    },
                    {
                        heading: 'Repérez les temps morts',
                        body: 'Entourez les étapes où personne n’a traité la demande. Si chacun pense qu’un collègue a déjà répondu dans la boîte partagée, attribuez chaque demande à une personne et précisez la prochaine action.',
                    },
                    {
                        heading: 'Simulez une absence',
                        body: 'Imaginez que la personne responsable soit absente demain. Un collègue peut-il retrouver le dernier message et les engagements pris ? Faites un essai de passation avec une demande fictive avant d’automatiser les rappels.',
                    },
                ],
            },
            {
                id: 'shared-desk',
                title: 'Essayez le bureau avant de l’acheter',
                intro: 'Un rouleau de ruban adhésif, une table et quelques minutes avec chaque équipe peuvent révéler ce qui échappe au plan.',
                sections: [
                    {
                        heading: 'Délimitez l’espace au sol',
                        body: 'Marquez l’emplacement du futur mobilier avec du ruban adhésif. Prévoyez la place que prennent un tiroir ouvert, une chaise reculée et une personne qui attend avec un sac.',
                    },
                    {
                        heading: 'Reproduisez une tâche courante',
                        body: 'Posez sur la table un écran, un clavier et une boîte de la taille de l’imprimante. Demandez à chacun d’accueillir une personne, de vérifier un rendez-vous et de remettre un document. Relevez les mouvements gênants.',
                    },
                    {
                        heading: 'Modifiez un élément à la fois',
                        body: 'Déplacez l’imprimante ou réorientez l’écran, puis répétez la même tâche. Notez la disposition retenue et les réglages nécessaires à chaque équipe. Appuyez-vous sur ces observations pour comparer les devis.',
                    },
                ],
            },
        ],
    },
} satisfies Record<'en' | 'fr', Collection>;
