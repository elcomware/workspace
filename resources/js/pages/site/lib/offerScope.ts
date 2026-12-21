// The existing catalogue IDs keep each scope attached to its offer if the menu changes.
type ScopeLine = [en: string, fr: string, ar: string];
type OfferScope = {
    before: ScopeLine;
    deliverables: ScopeLine;
    after: ScopeLine;
};

export const offerScope: Record<string, OfferScope> = {
    'offer-purpose': {
        before: [
            'Tell us where colleagues disagree about your purpose so we can plan one workshop with the right people.',
            'Repérons les points de désaccord sur votre mission pour réunir les bonnes personnes lors d’un atelier.',
            'أخبرونا أين تختلف آراء الزملاء حول رسالتكم لنُعِدّ ورشة عمل واحدة تجمع المعنيّين.',
        ],
        deliverables: [
            'You get a map of your audiences and their needs, plus a page explaining your purpose and what sets you apart.',
            'Vous recevez une cartographie de vos publics et de leurs besoins, ainsi qu’une page sur votre mission et ce qui vous distingue.',
            'تحصلون على خريطة للفئات التي تخدمونها واحتياجاتها، وصفحة توضّح رسالتكم وما يميّز مؤسستكم.',
        ],
        after: [
            'We help your team try the statement in a conversation with a new partner and flag any wording that needs work.',
            'Nous vous aidons à tester cette présentation auprès d’un nouveau partenaire et à repérer les formulations à clarifier.',
            'نساعد فريقكم على تجربة الصياغة في حديث مع شريك جديد وتحديد العبارات التي تحتاج إلى توضيح.',
        ],
    },
    'offer-voice': {
        before: [
            'Share the names and messages you use today, including the questions people still ask after reading them.',
            'Montrez-nous vos noms et messages actuels et les questions que vos lecteurs se posent encore.',
            'شاركونا الأسماء والرسائل التي تستخدمونها اليوم والأسئلة التي تبقى لدى الناس بعد قراءتها.',
        ],
        deliverables: [
            'You receive a short introduction, three service descriptions and a writing guide with examples in your own voice.',
            'Vous recevez une présentation courte, trois descriptions de services et un guide de rédaction avec des exemples adaptés à votre ton.',
            'تحصلون على نبذة موجزة وثلاثة أوصاف لخدماتكم ودليل للكتابة بأمثلة تعكس أسلوبكم.',
        ],
        after: [
            'We show a colleague how to adapt the same introduction for an email and a website.',
            'Nous montrons à un membre de votre équipe comment adapter la même présentation à un courriel et à une page web.',
            'نوضّح لأحد أفراد فريقكم كيف يكيّف النبذة نفسها لرسالة بريد إلكتروني وصفحة ويب.',
        ],
    },
    'offer-identity': {
        before: [
            'Bring your existing logo, if you have one, and two documents your team uses often.',
            'Apportez votre logo si vous en avez un et deux documents que votre équipe utilise souvent.',
            'أحضروا شعاركم الحالي إن وُجد ووثيقتين يستخدمهما فريقكم باستمرار.',
        ],
        deliverables: [
            'Your kit includes SVG and PNG logos, a visual style guide with your colours, and editable letterhead and slide templates.',
            'Votre kit comprend les logos en SVG et PNG, une charte graphique et des modèles modifiables de papier à en-tête et de diapositives.',
            'تشمل الحزمة الشعار بصيغتَي SVG وPNG ودليل الألوان والتصميم وقوالب قابلة للتعديل للمراسلات والعروض التقديمية.',
        ],
        after: [
            'We help staff choose the right logo file and prepare a letter without changing the master template.',
            'Nous aidons vos collègues à choisir le bon fichier de logo et à préparer un courrier en préservant le modèle original.',
            'نساعد الموظفين على اختيار ملف الشعار المناسب وإعداد خطاب مع الحفاظ على القالب الأصلي.',
        ],
    },
    'offer-technology': {
        before: [
            'We agree on the questions your five pages should answer and who will respond to enquiries.',
            'Nous définissons avec vous les questions auxquelles répondront les cinq pages et la personne qui traitera les demandes.',
            'نتّفق معكم على الأسئلة التي تجيب عنها الصفحات الخمس ومن سيتولّى الردّ على الاستفسارات.',
        ],
        deliverables: [
            'You receive a five-page website tested on phones and computers, a page editor, an enquiry form and a tracking board.',
            'Vous recevez un site de cinq pages testé sur téléphone et ordinateur, un éditeur, un formulaire et un tableau de suivi des demandes.',
            'تحصلون على موقع من خمس صفحات اختبرناه على الهاتف والحاسوب، مع محرّر للصفحات ونموذج للاستفسارات ولوحة لمتابعتها.',
        ],
        after: [
            'We show staff how to update a page and follow a test enquiry from the form to the tracking board.',
            'Nous guidons votre équipe pour modifier une page et suivre une demande test du formulaire au tableau de suivi.',
            'نرشد فريقكم إلى تحديث صفحة وتتبّع استفسار تجريبي من النموذج إلى لوحة المتابعة.',
        ],
    },
    'offer-software': {
        before: [
            'Walk us through one request and show us who receives it, checks it and gives final approval.',
            'Montrez-nous le parcours d’une demande et les personnes qui la reçoivent, la vérifient et la valident.',
            'اعرضوا علينا مسار طلب واحد ومن يستلمه ويراجعه ويعتمده.',
        ],
        deliverables: [
            'You get a working pilot for that process, with sample records, a view for each role and a progress dashboard.',
            'Vous recevez une application pilote fonctionnelle avec des dossiers fictifs, une vue par rôle et un tableau de suivi.',
            'تحصلون على تطبيق تجريبي يعمل لهذا الإجراء، مع سجلات نموذجية وواجهة لكل دور ولوحة لمتابعة التقدّم.',
        ],
        after: [
            'We review a test case with the people who handled it and identify changes to make before wider use.',
            'Nous examinons un dossier test avec les personnes qui l’ont traité et relevons les ajustements à prévoir avant de généraliser l’outil.',
            'نراجع حالة تجريبية مع الفريق الذي عالجها ونحدّد التعديلات اللازمة قبل توسيع الاستخدام.',
        ],
    },
    'offer-spaces': {
        before: [
            'Show us one room, who shares it and where people struggle to reach, see or move comfortably.',
            'Montrez-nous la pièce et indiquez qui l’utilise et où il est difficile de voir, de circuler ou d’atteindre le matériel.',
            'أرونا الغرفة وحدّدوا من يستخدمها وأين تصعب الرؤية أو الحركة أو الوصول إلى الأدوات براحة.',
        ],
        deliverables: [
            'You receive a measured room plan and a shortlist of furniture and equipment to source separately.',
            'Vous recevez un plan coté de la pièce et une sélection de meubles et de matériel à vous procurer séparément.',
            'تحصلون على مخطّط للغرفة بأبعادها وقائمة مختصرة بالأثاث والمعدّات التي تؤمّنونها بشكل منفصل.',
        ],
        after: [
            'We test the layout at full scale with your team and point out any clearances to check before ordering.',
            'Nous testons le plan à taille réelle avec votre équipe et indiquons les espaces de passage à vérifier avant de commander.',
            'نجرّب التوزيع بالحجم الفعلي مع فريقكم ونحدّد مسافات الحركة التي ينبغي التحقّق منها قبل الطلب.',
        ],
    },
    'offer-launch': {
        before: [
            'Bring your existing website or application, even if another team built it, and identify the records that must carry over.',
            'Présentez-nous votre site ou application, même si une autre équipe l’a créé, et précisez les données à conserver.',
            'اعرضوا علينا موقعكم أو تطبيقكم الحالي، حتى لو طوّره فريق آخر، وحدّدوا السجلات التي يجب نقلها.',
        ],
        deliverables: [
            'For one site, we back up the data, rehearse the migration and give you a launch checklist and a rollback procedure.',
            'Pour un site, nous sauvegardons les données, testons la migration et vous remettons une liste de contrôle et une procédure de retour arrière.',
            'لموقع واحد، ننشئ نسخة احتياطية ونجرّب نقل البيانات ونسلّمكم قائمة تحقّق للإطلاق وخطوات استعادة النسخة السابقة.',
        ],
        after: [
            'After launch, we check that people can sign in and that key records match the originals.',
            'Après la mise en ligne, nous vérifions les accès et comparons les données essentielles aux originaux.',
            'بعد الإطلاق، نتحقّق من إمكان تسجيل الدخول ومن تطابق السجلات الأساسية مع أصولها.',
        ],
    },
    'offer-environment': {
        before: [
            'Share your approved layout and confirm which desk, screen and other equipment you will supply.',
            'Transmettez-nous le plan validé et précisez quels meubles, écrans et autres équipements vous fournirez.',
            'شاركونا المخطّط المعتمد وحدّدوا المكتب والشاشة وسائر المعدّات التي ستوفّرونها.',
        ],
        deliverables: [
            'You get one installed workstation with your equipment, neatly routed cables and a signed equipment record.',
            'Nous installons un poste avec votre matériel, organisons les câbles et vous remettons un inventaire signé.',
            'نركّب محطّة عمل واحدة بمعدّاتكم ونرتّب الكابلات ونسلّمكم سجلًّا موقّعًا للمعدّات.',
        ],
        after: [
            'We check the workstation on site with each user and show them how to adjust it between shifts.',
            'Sur place, nous vérifions le poste avec chaque utilisateur et lui montrons comment refaire les réglages à la relève.',
            'نفحص المحطّة في الموقع مع كل مستخدم ونريه كيف يضبطها عند تبدّل المناوبات.',
        ],
    },
    'offer-training': {
        before: [
            'Tell us which tools you already use and which tasks colleagues still need help completing.',
            'Indiquez-nous les outils que vous utilisez déjà et les tâches pour lesquelles vos collègues ont encore besoin d’aide.',
            'أخبرونا بالأدوات التي تستخدمونها حاليًا والمهام التي ما زال زملاؤكم يحتاجون إلى مساعدة لإنجازها.',
        ],
        deliverables: [
            'Your team practises those tasks in one hands-on session and keeps an illustrated guide for daily use.',
            'Votre équipe s’exerce à ces tâches pendant une séance pratique et conserve un guide illustré pour le quotidien.',
            'يتدرّب فريقكم على تلك المهام في جلسة عملية واحدة ويحتفظ بدليل مصوّر للاستخدام اليومي.',
        ],
        after: [
            'For two weeks after the session, we answer questions as colleagues put their training into practice.',
            'Pendant les deux semaines qui suivent la séance, nous répondons aux questions de vos collègues sur la mise en pratique.',
            'نجيب عن أسئلة زملائكم أثناء تطبيق ما تعلّموه لمدّة أسبوعين بعد الجلسة.',
        ],
    },
};

export const arabicOfferScope: Record<string, string> = Object.fromEntries(
    Object.values(offerScope).flatMap((scope) =>
        Object.values(scope).map(([en, , ar]) => [en, ar]),
    ),
);
