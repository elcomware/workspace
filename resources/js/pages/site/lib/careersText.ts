// French and Arabic share the same phrase keys as the locale editor. Only
// literal demo phrases are translated. New vacancy text stays as published.
const copy: Record<string, [string, string]> = {
    'Careers at Elcomware': ['Carrières chez Elcomware', 'العمل لدى Elcomware'],
    'Find an open role and see how we hire.': [
        'Découvrez nos offres et les étapes du recrutement.',
        'اطّلعوا على الوظائف المتاحة ومراحل التوظيف.',
    ],
    'Make everyday work easier.': [
        'Facilitez le travail au quotidien.',
        'ساهموا في تسهيل العمل اليومي.',
    ],
    'Help a school simplify admissions, design a clearer identity or adapt a workspace to the people who use it.':
        [
            'Aidez une école à simplifier les admissions, créez une identité plus claire ou adaptez un espace de travail à ses utilisateurs.',
            'ساعدوا مدرسة على تبسيط القبول أو صمّموا هوية أوضح أو هيّئوا مساحة عمل تناسب مستخدميها.',
        ],
    'Your first days with us': [
        'Vos premiers jours avec nous',
        'أيامكم الأولى معنا',
    ],
    'A named colleague coordinates your arrival. Together you plan your first assignments, set up your tools and agree when to review progress.':
        [
            'Une personne de l’équipe coordonne votre accueil. Ensemble, vous préparez vos premières missions, configurez vos outils et fixez une date pour faire le point.',
            'يتولى أحد الزملاء تنسيق انضمامكم. تحددون معًا أولى مهامكم وتجهّزون أدواتكم وتتفقون على موعد لمراجعة التقدّم.',
        ],
    'Meet the studio': ['Découvrir le studio', 'تعرّفوا على الاستوديو'],
    'Explore our work': ['Nos projets', 'استكشف أعمالنا'],
    'Enable JavaScript to view open positions and apply.': [
        'Activez JavaScript pour consulter les postes et postuler.',
        'فعّلوا جافاسكريبت للاطّلاع على الوظائف المتاحة والتقدّم إليها.',
    ],
    'Open positions': ['Postes ouverts', 'الوظائف المتاحة'],
    'Fictional vacancies for testing': [
        'Offres fictives de démonstration',
        'وظائف تجريبية فقط',
    ],
    'Loading open positions…': ['Chargement des offres…', 'جارٍ تحميل الوظائف…'],
    'No positions are currently open. Check back for new postings.': [
        'Aucun poste n’est ouvert pour le moment. Revenez consulter nos prochaines offres.',
        'لا توجد وظائف شاغرة حاليًا. عودوا لاحقًا للاطّلاع على الفرص الجديدة.',
    ],
    'This role is no longer available.': [
        'Ce poste n’est plus disponible.',
        'لم تعد هذه الوظيفة متاحة.',
    ],
    'Search positions': ['Rechercher un poste', 'البحث عن وظيفة'],
    'Role, team or location': [
        'Poste, équipe ou lieu',
        'المسمّى أو الفريق أو المكان',
    ],
    'Clear search': ['Effacer la recherche', 'مسح البحث'],
    'No positions match your search.': [
        'Aucun poste ne correspond à votre recherche.',
        'لا توجد وظائف مطابقة لبحثكم.',
    ],
    'We could not load open positions. Please try again.': [
        'Impossible de charger les offres. Veuillez réessayer.',
        'تعذّر تحميل الوظائف. يرجى المحاولة مجددًا.',
    ],
    Retry: ['Réessayer', 'إعادة المحاولة'],
    'Open until filled': ['Jusqu’à pourvoi du poste', 'حتى شغل الوظيفة'],
    'Apply by': ['Date limite', 'آخر موعد للتقديم'],
    'View role and apply': [
        'Voir le poste et postuler',
        'الاطّلاع على الوظيفة والتقدّم',
    ],
    'All open positions': ['Tous les postes ouverts', 'كل الوظائف المتاحة'],
    'What we look for': ['Compétences recherchées', 'ما نبحث عنه'],
    'Interview stages': ['Étapes du recrutement', 'مراحل المقابلات'],
    'Go to application': ['Accéder au formulaire', 'الانتقال إلى الاستمارة'],
    'Apply for this role': ['Postuler à ce poste', 'التقدّم لهذه الوظيفة'],
    'This is a demo. Use fictional details only. The hiring team can review your application until the demo is reset.':
        [
            'Ceci est une démonstration. Utilisez uniquement des données fictives. L’équipe de recrutement pourra consulter votre candidature jusqu’à la réinitialisation de la démo.',
            'هذا نموذج تجريبي. استخدموا بيانات وهمية فقط. يمكن لفريق التوظيف مراجعة طلبكم حتى إعادة ضبط النموذج.',
        ],
    'Full name': ['Nom et prénom', 'الاسم الكامل'],
    'Email address': ['Adresse e-mail', 'البريد الإلكتروني'],
    'Phone (optional)': ['Téléphone (facultatif)', 'الهاتف (اختياري)'],
    'Submit application': ['Envoyer ma candidature', 'إرسال الطلب'],
    'The hiring team can now review your application.': [
        'L’équipe de recrutement peut maintenant consulter votre candidature.',
        'يمكن لفريق التوظيف الآن مراجعة طلبكم.',
    ],
    'Relevant experience': ['Expérience pertinente', 'الخبرة ذات الصلة'],
    'Describe a project and how your contribution helped someone.': [
        'Décrivez un projet et expliquez comment votre contribution a aidé quelqu’un.',
        'صِفوا مشروعًا وكيف ساعدت مساهمتكم شخصًا ما.',
    ],
    'Portfolio reference (optional)': [
        'Référence de portfolio (facultatif)',
        'مرجع لنماذج الأعمال (اختياري)',
    ],
    'I am using fictional details.': [
        'J’utilise des données fictives.',
        'أستخدم بيانات وهمية.',
    ],
    'Submit demo application': [
        'Envoyer la candidature fictive',
        'إرسال الطلب التجريبي',
    ],
    'Saving…': ['Enregistrement…', 'جارٍ الحفظ…'],
    'Application received': ['Candidature reçue', 'تم استلام الطلب'],
    'The hiring team can now review your sample application. No email was sent.':
        [
            'L’équipe de recrutement peut maintenant consulter votre candidature fictive. Aucun e-mail n’a été envoyé.',
            'يمكن لفريق التوظيف الآن مراجعة طلبكم التجريبي. لم تُرسل أي رسالة إلكترونية.',
        ],
    'View open positions': ['Voir les postes ouverts', 'عرض الوظائف المتاحة'],
    'Check your details, the deadline and whether you have already applied for this role.':
        [
            'Vérifiez vos coordonnées, la date limite et si vous avez déjà postulé à ce poste.',
            'تحقّقوا من بياناتكم والمهلة النهائية وما إذا سبق لكم التقدّم لهذه الوظيفة.',
        ],
    'The connection was interrupted. Your details are still here.': [
        'La connexion a été interrompue. Vos réponses sont toujours affichées.',
        'انقطع الاتصال. ما زالت بياناتكم هنا.',
    ],
    'Too many attempts. Wait a moment and try again. Your answers are still here.':
        [
            'Trop de tentatives. Patientez un instant puis réessayez. Vos réponses sont conservées.',
            'محاولات كثيرة. يرجى الانتظار قليلاً ثم المحاولة مجدداً. ما زالت إجاباتكم محفوظة.',
        ],
    'The workspace is busy. Please submit again.': [
        'L’espace est occupé. Veuillez renvoyer votre candidature.',
        'مساحة العمل مشغولة. يرجى إعادة الإرسال.',
    ],
    'The demo workspace is full.': [
        'L’espace de démonstration est plein.',
        'مساحة العمل التجريبية ممتلئة.',
    ],
    'Service designer': ['Designer de services', 'مصمّم خدمات'],
    'View Service designer and apply': [
        'Voir le poste de designer de services et postuler',
        'الاطّلاع على وظيفة مصمّم خدمات والتقدّم لها',
    ],
    'Design and technology': [
        'Conception et technologie',
        'التصميم والتكنولوجيا',
    ],
    'Lomé · Hybrid': ['Lomé · Hybride', 'لومي · عمل هجين'],
    'Work with reception staff, families and software engineers to improve the way a school handles applications. Observe a handover, map the steps and test a clearer process with the people who use it.':
        [
            'Travaillez avec l’accueil, les familles et les équipes techniques pour simplifier les admissions d’une école. Observez la transmission d’un dossier, décrivez les étapes et testez une procédure plus claire avec les utilisateurs.',
            'اعملوا مع موظفي الاستقبال والأسر ومهندسي البرمجيات لتحسين معالجة طلبات الالتحاق بإحدى المدارس. راقبوا تسليم الملف وارسموا الخطوات وجرّبوا مسارًا أوضح مع مستخدميه.',
        ],
    'Bring a work sample showing how feedback changed a design. Experience facilitating a small group and communicating decisions clearly will help you in this role.':
        [
            'Présentez un exemple de création que vous avez modifiée après avoir recueilli des avis. Une expérience de l’animation de petits groupes et la capacité à expliquer vos choix seront utiles.',
            'أحضروا نموذجًا يوضح أثر الملاحظات على تصميمكم. تفيدكم خبرة إدارة النقاش في مجموعة صغيرة وشرح القرارات بوضوح.',
        ],
    'Role fit': ['Adéquation au poste', 'ملاءمة الوظيفة'],
    'Practical exercise': ['Exercice pratique', 'تمرين عملي'],
    'Team interview': ['Entretien avec l’équipe', 'مقابلة مع الفريق'],
    'Listening and facilitation': [
        'Écoute et animation',
        'الإصغاء وإدارة النقاش',
    ],
    'Clarity of design decisions': [
        'Clarté des choix de conception',
        'وضوح قرارات التصميم',
    ],
    'Practical testing': ['Tests en situation réelle', 'الاختبار العملي'],
};
export const careerText = (lang: 'en' | 'fr') => (en: string) =>
    lang === 'fr' && Object.hasOwn(copy, en) ? copy[en][0] : en;
export const arabicCareers = Object.fromEntries(
    Object.entries(copy).map(([en, [, ar]]) => [en, ar]),
);
