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
                title: 'Identity and media',
                intro: 'Give people a clear, consistent way to recognise your organisation and understand its work.',
                problem:
                    'When each team describes the organisation differently, start with what they do and who they serve.',
                deliverables: [
                    'Positioning, messages and visual identity',
                    'Editable templates for everyday communication',
                    'Photography or video when the brief calls for it',
                ],
                handover:
                    'Try the new identity on a real document. We hand over the approved files and explain how to use them.',
            },
            {
                id: 'technology',
                title: 'Digital workflows',
                intro: 'Build a website, portal or software around the way your team actually works.',
                problem:
                    'A family fills in a form online. At reception, someone types the same details again. We follow the request before deciding what to change.',
                deliverables: [
                    'Editable websites organised around visitors’ needs',
                    'Staff and client portals with clear access for each role',
                    'Education management and other workflows for forms, records and approvals',
                ],
                handover:
                    'Your staff try a working version before sign-off. We hand over the agreed tools and instructions for the people who will maintain them.',
            },
            {
                id: 'environment',
                title: 'Workspaces and labs',
                intro: 'Plan and equip work and learning spaces around the people who use them.',
                problem:
                    'Before ordering furniture or equipment, try an ordinary task at the proposed workstation and see where people reach, turn or need room.',
                deliverables: [
                    'Measured layouts for offices, reception areas and IT or science labs',
                    'Hardware and ergonomic furniture suited to users’ age and needs',
                    'Installation and a practical handover when included in the brief',
                ],
                handover:
                    'We agree what to plan, supply or install. Before handover, staff check the agreed setup through an everyday task.',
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
                        body: 'Find a notice that went to families, donors or partners. Ask its author where the template came from and how they knew it was current. Compare the file with the approved master, looking at the logo version, contact details and date. If a colleague cannot find the master in under a minute, the location and naming convention need work before design changes.',
                    },
                    {
                        heading: 'Test the difficult cases',
                        body: 'Try a long recipient name, a two-line subject, a French version and a second page. Print at actual size on the office printer. Check that the logo, margins, signature and footer remain in place and that the body is readable without shrinking type. Test black-and-white output as well as colour. If small text disappears, change the template rather than expecting staff to repair every document.',
                    },
                    {
                        heading: 'Make the source easy to reuse',
                        body: 'Keep an editable master separate from signed PDFs. Identify the few areas authors can change, leave a text style for common headings and use ordinary fonts that the team can open. Give the file a version and effective date. Withdraw outdated masters from shared folders without deleting historical correspondence.',
                    },
                    {
                        heading: 'Hand it to a colleague',
                        body: 'Ask someone outside communications to draft a fresh notice and export a PDF. Do not coach them during the first attempt. Record the time, the steps that caused hesitation, and visual errors in the result. Add short guidance beside the relevant field and repeat the same exercise with another colleague.',
                    },
                    {
                        heading: 'Decide when the system is ready',
                        body: 'Agree a simple acceptance rule: the document uses the correct identity, can be edited independently, prints without clipping, and carries a clear next action. Keep a small record of each test and the master version. Repeat whenever the identity or contact details change. A consistent result from ordinary staff is stronger evidence than a polished sample made by the designer.',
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
                        body: 'Choose a recent enquiry, anonymise it and reconstruct the timeline with the people who handled it. Record arrival, first acknowledgement, assessment, decision and useful reply. Note where the same information was copied. Draw the actual route, not the one described in the procedure.',
                    },
                    {
                        heading: 'Separate work from waiting',
                        body: 'For each step write down the active handling time and the elapsed time. A request may need ten minutes of work but wait two days between desks. Distinguish the queue from the task so the team can address delays without accelerating the wrong activity.',
                    },
                    {
                        heading: 'Name the next action',
                        body: 'Give each request one current owner, a visible status and the next action or date. A shared inbox is not an owner. Decide what happens if the request is incomplete, unsuitable or urgent. Record the minimal information someone else needs, rather than transferring every attachment or exposing private details.',
                    },
                    {
                        heading: 'Test a day of absence',
                        body: 'Rehearse a handover using a sample request. The next colleague should locate the last commitment, see who can make a decision, and know when to update the sender. Try an incomplete request and a duplicate request too. Record what the system did not make clear before creating automatic reminders.',
                    },
                    {
                        heading: 'Measure the change',
                        body: 'For one week compare a small set of similar requests before and after the revised process. Record median time to a useful reply, the oldest open request, missed handovers and repeated entry. Do not treat a quick acknowledgement as a resolved enquiry. Review the exceptions with staff and choose the next single change based on what you observe.',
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
                        body: 'Use tape to mark the proposed furniture on the floor. Include an open drawer, a chair pulled back, the printer access area and a visitor waiting with a bag. Keep routes to doors clear. Use actual measured dimensions and ask both shifts to examine the temporary layout before buying.',
                    },
                    {
                        heading: 'Rehearse a real task',
                        body: 'Place the screen, keyboard and a box the size of the printer on the table. Ask each person to greet a visitor, check a booking and pass over a document. Observe reaching, twisting, glare and whether staff can see and hear visitors comfortably. Include the person who cleans or maintains the workstation.',
                    },
                    {
                        heading: 'Include different users',
                        body: 'Test the same task with staff of different heights and with a seated visitor. Check whether they can approach, write, use a device and move away without assistance. Treat accessibility, safe routes and equipment clearance as acceptance requirements. Consult appropriate local requirements and qualified specialists where needed.',
                    },
                    {
                        heading: 'Change one thing and repeat',
                        body: 'Move the printer or angle the display, then repeat the same task. Photograph the empty mock-up and take notes about the dimensions and adjustments; avoid collecting personal documents or faces. Ask whether the change improved the task without making the next person’s work harder. Compare the alternatives against the same observations.',
                    },
                    {
                        heading: 'Put the evidence into the purchase',
                        body: 'Translate the preferred arrangement into a short supplier brief: dimensions, adjustment range, cable and maintenance access, on-site test and handover. Agree what must be demonstrated before acceptance. Verify that the final furniture works for both shifts with their actual equipment, not just that it matches the drawing.',
                    },
                ],
            },
        ],
    },
    fr: {
        services: [
            {
                id: 'identity',
                title: 'Identité et communication',
                intro: 'Aidez vos publics à reconnaître votre organisation et à comprendre son travail, quel que soit le support.',
                problem:
                    'Lorsque les équipes présentent l’organisation de différentes façons, partons de leur travail et des publics qu’elles accompagnent.',
                deliverables: [
                    'Positionnement, messages et identité visuelle',
                    'Modèles modifiables pour la communication quotidienne',
                    'Photographie ou vidéo selon les besoins du projet',
                ],
                handover:
                    'Testons la nouvelle identité sur un document concret. Nous remettons les fichiers validés et expliquons comment les utiliser.',
            },
            {
                id: 'technology',
                title: 'Outils et processus numériques',
                intro: 'Créez un site, un portail ou un logiciel adapté au fonctionnement réel de votre équipe.',
                problem:
                    'Une famille remplit un formulaire en ligne. À l’accueil, un collègue ressaisit les mêmes informations. Nous suivons la demande avant de décider ce qui doit changer.',
                deliverables: [
                    'Sites modifiables organisés autour des besoins des visiteurs',
                    'Portails pour les équipes et les clients, avec des accès adaptés à chaque rôle',
                    'Gestion scolaire et autres processus pour les formulaires, les dossiers et les validations',
                ],
                handover:
                    'Votre équipe essaie une version fonctionnelle avant validation. Nous transmettons les outils convenus et les consignes aux personnes chargées de leur maintenance.',
            },
            {
                id: 'environment',
                title: 'Espaces de travail et laboratoires',
                intro: 'Aménagez et équipez vos espaces de travail et d’apprentissage en fonction de leurs utilisateurs.',
                problem:
                    'Avant de commander le mobilier ou le matériel, essayez un geste du quotidien au futur poste et repérez les mouvements difficiles ou le manque de place.',
                deliverables: [
                    'Plans cotés pour les bureaux, les accueils et les laboratoires informatiques ou scientifiques',
                    'Matériel et mobilier ergonomique adaptés à l’âge et aux besoins des utilisateurs',
                    'Installation et prise en main lorsque le projet le prévoit',
                ],
                handover:
                    'Nous convenons de ce qu’il faut concevoir, fournir ou installer. Avant la remise, l’équipe vérifie l’aménagement lors d’une tâche quotidienne.',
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
                        body: 'Choisissez une note destinée aux familles, aux donateurs ou aux partenaires. Demandez à son auteur où il a trouvé le modèle et comment il a vérifié sa version. Comparez le fichier au modèle validé : logo, coordonnées et date. Si un collègue ne retrouve pas le fichier de référence en une minute, revoyez son emplacement et son nom avant de modifier la mise en page.',
                    },
                    {
                        heading: 'Testez les cas difficiles',
                        body: 'Essayez un nom de destinataire long, un objet sur deux lignes, une version anglaise et une deuxième page. Imprimez à taille réelle sur l’imprimante du bureau. Vérifiez le logo, les marges, la signature et le pied de page, sans réduire la taille du texte. Testez aussi le noir et blanc. Si les petits caractères disparaissent, corrigez le modèle plutôt que chaque courrier.',
                    },
                    {
                        heading: 'Facilitez la réutilisation',
                        body: 'Séparez le modèle modifiable des PDF signés. Identifiez les zones que les auteurs peuvent changer, prévoyez les styles de titres usuels et utilisez des polices disponibles pour l’équipe. Indiquez la version et la date d’effet. Retirez les anciens modèles des dossiers partagés sans effacer les courriers historiques.',
                    },
                    {
                        heading: 'Confiez le modèle à un collègue',
                        body: 'Demandez à une personne extérieure au service communication de rédiger une note et de l’exporter en PDF. Laissez-la effectuer le premier essai sans aide. Notez le temps, les hésitations et les erreurs visuelles. Ajoutez une courte indication près du champ concerné, puis recommencez avec un autre collègue.',
                    },
                    {
                        heading: 'Fixez les critères de validation',
                        body: 'Convenez de critères simples : respect de l’identité, modification autonome, impression sans coupure et action suivante claire. Conservez une trace des essais et de la version du modèle. Répétez-les lorsque l’identité ou les coordonnées changent. Un résultat cohérent obtenu par le personnel vaut mieux qu’un bel exemple réalisé uniquement par le graphiste.',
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
                        body: 'Choisissez une demande récente, anonymisez-la et reconstituez sa chronologie avec les personnes qui l’ont traitée. Notez l’arrivée, le premier accusé de réception, l’analyse, la décision et la réponse utile. Repérez les doubles saisies. Dessinez le parcours réel, pas celui décrit dans la procédure.',
                    },
                    {
                        heading: 'Distinguez travail et attente',
                        body: 'Pour chaque étape, notez le temps de traitement actif et le délai écoulé. Une demande peut nécessiter dix minutes de travail et attendre deux jours entre deux bureaux. Distinguez la file d’attente de la tâche pour réduire les délais au bon endroit.',
                    },
                    {
                        heading: 'Précisez la prochaine action',
                        body: 'Attribuez à chaque demande un responsable, un statut visible et une prochaine action ou date. Une boîte partagée n’est pas un responsable. Prévoyez les cas de demande incomplète, hors périmètre ou urgente. Conservez les informations utiles à la passation, sans transmettre toutes les pièces ni exposer de données privées.',
                    },
                    {
                        heading: 'Simulez une absence',
                        body: 'Faites un essai de passation avec une demande fictive. Le collègue doit retrouver le dernier engagement, identifier le décideur et savoir quand informer l’expéditeur. Testez aussi une demande incomplète et un doublon. Notez ce que le système ne rend pas clair avant d’automatiser les rappels.',
                    },
                    {
                        heading: 'Mesurez le changement',
                        body: 'Pendant une semaine, comparez quelques demandes similaires avant et après la modification. Relevez le délai médian de réponse utile, la demande ouverte la plus ancienne, les passations manquées et les doubles saisies. Un accusé de réception rapide n’est pas une demande résolue. Examinez les exceptions avec l’équipe, puis choisissez une seule amélioration à partir des observations.',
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
                        body: 'Marquez le mobilier prévu avec du ruban adhésif. Tenez compte du tiroir ouvert, de la chaise reculée, de l’accès à l’imprimante et d’une personne en attente avec un sac. Laissez libres les accès aux portes. Utilisez les dimensions mesurées et invitez les deux équipes à examiner l’aménagement provisoire avant l’achat.',
                    },
                    {
                        heading: 'Reproduisez une tâche courante',
                        body: 'Posez sur la table un écran, un clavier et une boîte à la taille de l’imprimante. Demandez à chacun d’accueillir un visiteur, de vérifier un rendez-vous et de remettre un document. Observez les gestes, les torsions, les reflets et le confort des échanges. Associez la personne chargée du nettoyage ou de l’entretien.',
                    },
                    {
                        heading: 'Associez des utilisateurs différents',
                        body: 'Testez la même tâche avec des personnes de tailles différentes et un visiteur assis. Vérifiez si chacun peut s’approcher, écrire, utiliser un appareil et repartir sans aide. Traitez l’accessibilité, les passages sûrs et le dégagement du matériel comme des critères de validation. Consultez les règles locales et les spécialistes compétents au besoin.',
                    },
                    {
                        heading: 'Modifiez un élément à la fois',
                        body: 'Déplacez l’imprimante ou orientez l’écran, puis répétez la même tâche. Photographiez la maquette vide et notez les dimensions et réglages, sans recueillir de documents personnels ni de visages. Vérifiez que la modification facilite la tâche sans compliquer celle du collègue suivant. Comparez les variantes avec les mêmes critères.',
                    },
                    {
                        heading: 'Intégrez les observations à l’achat',
                        body: 'Transformez l’aménagement retenu en cahier des charges court : dimensions, réglages, accès aux câbles et à l’entretien, essai sur site et prise en main. Convenez des démonstrations nécessaires avant réception. Vérifiez le mobilier final avec les équipements réels des deux équipes, pas seulement sa conformité au dessin.',
                    },
                ],
            },
        ],
    },
} satisfies Record<'en' | 'fr', Collection>;
