<?php

namespace Modules\Publishing\Database\Seeders;

use App\Models\Membership;
use App\Models\Organization;
use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;
use Modules\Publishing\Actions\SaveMenuBuilder;
use Modules\Publishing\Models\MenuItem;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Services\MenuTree;

/**
 * Idempotent demo rows for the Menu builder (organisation elcomware-studio):
 * publishes the prototype's header, footer, CTA, studio statement and public
 * contact details across all attached locales when keyed menu items are absent.
 */
class MenusDemoSeeder extends Seeder
{
    public function run(): void
    {
        DemoData::assertAllowed();

        $organization = Organization::query()->where('slug', 'elcomware-studio')->first();
        $site = $organization === null ? null : Site::query()->where('organization_id', $organization->id)->orderBy('id')->first();
        if ($organization === null || $site === null) {
            return;
        }

        $hasKeyed = MenuItem::query()
            ->where('organization_id', $organization->id)
            ->whereNotNull('key')
            ->exists();
        if ($hasKeyed) {
            return;
        }

        $actor = Membership::query()->where('organization_id', $organization->id)->orderBy('id')->first();
        if ($actor === null) {
            return;
        }

        $tags = app(MenuTree::class)->languages($site)->pluck('tag')->map(static fn (mixed $t): string => (string) $t)->all();
        if ($tags === []) {
            return;
        }

        $t = static function (string $en, string $fr) use ($tags): array {
            $out = [];
            foreach ($tags as $tag) {
                $out[$tag] = str_starts_with(strtolower($tag), 'fr') ? $fr : $en;
            }

            return $out;
        };

        $link = static fn (string $id, string $en, string $fr, string $icon, string $href, string $descEn = '', string $descFr = ''): array => [
            'id' => $id,
            'label' => $t($en, $fr),
            'desc' => $t($descEn, $descFr),
            'icon' => $icon,
            'href' => $href,
            'hidden' => false,
        ];

        $col = static fn (string $id, string $en, string $fr, string $icon, string $href, array $links): array => [
            'id' => $id,
            'label' => $t($en, $fr),
            'desc' => $t('', ''),
            'icon' => $icon,
            'href' => $href,
            'hidden' => false,
            'links' => $links,
        ];

        $grp = static fn (string $id, string $en, string $fr, string $icon, string $href, array $columns): array => [
            'id' => $id,
            'label' => $t($en, $fr),
            'desc' => $t('', ''),
            'icon' => $icon,
            'href' => $href,
            'hidden' => false,
            'columns' => $columns,
        ];

        $dir = static fn (string $id, string $en, string $fr, string $icon, string $href, array $links): array => $grp(
            $id, $en, $fr, $icon, $href, [$col($id.'-links', $en, $fr, $icon, $href, $links)]
        );

        $discover = '/services/identity/';
        $develop = '/services/technology/';
        $deploy = '/services/environment/';
        $planner = $link('estimate', 'Compare options', 'Comparer les offres', 'plans', '/pricing/');

        $document = [
            'contact' => [
                'organisation' => 'Elcomware',
                'address' => "[Street address]\n[PO Box] · Lomé, Togo",
                'phone' => '+228 XX XX XX XX',
                'email' => 'contact@elcomware.example',
                'linkedin' => '',
                'github' => 'https://github.com/elcomware',
                'whatsapp' => '',
                'facebook' => '',
                'instagram' => '',
                'youtube' => '',
                'x' => '',
            ],
            'header' => [
                $grp('services', 'Our services', 'Nos services', 'layers', '/services/', [
                    $col('discover', 'Brand & identity', 'Marque et identité', 'compass', $discover, [
                        $link('purpose', 'Purpose & positioning', 'Mission et positionnement', 'target', $discover.'#offer-purpose', 'Who you serve and why your work matters.', 'Vos publics et votre raison d’être.'),
                        $link('voice', 'Naming & messaging', 'Nom et messages', 'messages', $discover.'#offer-voice', 'A name, a voice and the words to tell your story.', 'Un nom, un ton et les mots pour raconter votre histoire.'),
                        $link('identity', 'Visual identity', 'Identité visuelle', 'palette', $discover.'#offer-identity', 'Logo, colours, type and brand guidelines.', 'Logo, couleurs, typographie et charte graphique.'),
                    ]),
                    $col('develop', 'Websites, software & spaces', 'Sites, logiciels et espaces', 'layers', $develop, [
                        $link('websites', 'Websites', 'Sites web', 'monitor', $develop.'#offer-technology', 'A site your team can update.', 'Un site facile à mettre à jour.'),
                        $link('software', 'Software & workflows', 'Logiciels et processus', 'code', $develop.'#offer-software', 'Bring tasks, records and approvals together.', 'Reliez tâches, dossiers et validations.'),
                        $link('spaces', 'Ergonomic spaces', 'Espaces ergonomiques', 'armchair', $develop.'#offer-spaces', 'A measured layout and equipment list.', 'Un plan coté et une liste d’équipements.'),
                    ]),
                    $col('deploy', 'Installation & training', 'Installation et formation', 'rocket', $deploy, [
                        $link('launch', 'Launch & migration', 'Mise en ligne et migration', 'cloud', $deploy.'#offer-launch', 'Test a migration and plan the switch.', 'Testez la migration et planifiez la bascule.'),
                        $link('installation', 'Installation & fit-out', 'Installation et aménagement', 'wrench', $deploy.'#offer-environment', 'Set up each workstation, from desk to device.', 'Installez chaque poste, du bureau à l’écran.'),
                        $link('training', 'Training & support', 'Formation et assistance', 'graduation', $deploy.'#offer-training', 'A practical session and two weeks of support.', 'Un atelier pratique et deux semaines de suivi.'),
                    ]),
                    $col('products', 'Our products', 'Nos produits', 'grid', '/products/', [
                        $link('studiora', 'Studiora', 'Studiora', 'panels', '/products/#studiora', 'Visual site builder in development.', 'Éditeur visuel de sites en développement.'),
                        $link('booksmith', 'BookSmith', 'BookSmith', 'book', '/products/#booksmith', 'Book publishing tool in development.', 'Outil d’édition de livres en développement.'),
                        $planner,
                    ]),
                ]),
                $grp('work', 'Explore our work', 'Nos projets', 'folder', '/work/', [
                    $col('brand-work', 'Brand identity', 'Identité visuelle', 'palette', '/work/school/', [
                        $link('school', 'School admissions kit', 'Dossier d’admission', 'file', '/work/school/', 'One identity across letters, forms and signage.', 'Une identité pour les courriers, formulaires et panneaux.'),
                    ]),
                    $col('web-work', 'Websites', 'Sites web', 'monitor', '/work/library/', [
                        $link('library', 'Library website', 'Site de bibliothèque', 'book', '/work/library/', 'Help readers find the information they need.', 'Aider les lecteurs à trouver les informations utiles.'),
                    ]),
                    $col('software-work', 'Software', 'Logiciels', 'code', '/work/ngo/', [
                        $link('ngo', 'Grant review workflow', 'Suivi des subventions', 'layers', '/work/ngo/', 'Follow an application from receipt to decision.', 'Suivre une demande du dépôt à la décision.'),
                    ]),
                    $col('space-work', 'Workspaces', 'Espaces de travail', 'armchair', '/work/reception/', [
                        $link('reception', 'Reception redesign', 'Réaménagement de l’accueil', 'building', '/work/reception/', 'A shared desk that works across shifts.', 'Un comptoir adapté à plusieurs équipes.'),
                    ]),
                ]),
                $grp('about', 'About us', 'À propos', 'people', '/about/', [
                    $col('studio', 'Elcomware', 'Elcomware', 'building', '/about/', [
                        $link('story', 'Our story', 'Notre histoire', 'book', '/about/', 'Why we design around the people doing the work.', 'Pourquoi nous partons du travail réel de chacun.'),
                        $link('process', 'How we work', 'Notre méthode', 'compass', '/about/#method', 'Start with the work you need today.', 'Partir de vos besoins actuels.'),
                    ]),
                    $col('contact', 'Work with us', 'Travailler ensemble', 'briefcase', '/contact/', [
                        $link('brief', 'Start a project', 'Parler d’un projet', 'pen', '/contact/', 'Tell us about your team and its priorities.', 'Présentez-nous votre équipe et ses priorités.'),
                        $link('client', 'Client portal', 'Portail client', 'shield', '/work/elcomware-studio/portal', 'Review progress, files and support requests.', 'Suivre vos projets, fichiers et demandes d’aide.'),
                    ]),
                ]),
                $grp('journal', 'Resources', 'Ressources', 'book', '/resources/', [
                    $col('reading', 'Studio journal', 'Journal du studio', 'pen', '/insights/', [
                        $link('posts', 'All articles', 'Tous les articles', 'booklet', '/insights/', 'Advice on identity, software and spaces.', 'Des conseils en identité, logiciels et espaces.'),
                        $link('guides', 'Publications', 'Publications', 'book', '/resources/#publications', 'Download our practical guides.', 'Téléchargez nos guides pratiques.'),
                    ]),
                    $col('files', 'Free templates', 'Modèles gratuits', 'folder', '/resources/#templates', [
                        $link('map', 'Workflow map', 'Cartographie des processus', 'layers', '/resources/#workflow-plan'),
                        $link('checks', 'Launch checklist', 'Liste de contrôle du lancement', 'rocket', '/resources/#launch-check'),
                        $link('paper', 'Letterhead', 'Papier à en-tête', 'file', '/resources/#letterhead'),
                        $link('profile', 'Identity profile', 'Profil de marque', 'plans', '/resources/#identity-profile'),
                    ]),
                    $col('guided', 'Free tools', 'Outils gratuits', 'tool', '/resources/#tools', [
                        $link('identity-check', 'Identity discovery', 'Diagnostic d’identité', 'compass', '/discover/', 'Get an initial proposal for your organisation.', 'Obtenez une première proposition adaptée.'),
                        $link('workflow', 'Workflow planner', 'Planificateur de processus', 'layers', '/develop/', 'Map a task and spot delays.', 'Repérez les étapes qui ralentissent le travail.'),
                        $link('launch-tool', 'Launch readiness check', 'Vérification avant lancement', 'rocket', '/deploy/', 'Check what still needs attention.', 'Vérifiez les préparatifs en cours.'),
                        $link('designer', 'Letterhead designer', 'Créateur de papier à en-tête', 'palette', '/letterhead/', 'Create and print a letterhead.', 'Créez et imprimez votre papier à en-tête.'),
                    ]),
                ]),
                $grp('workspace', 'Workspace', 'Espaces', 'grid', '/dashboard', [
                    $col('access', 'Access', 'Accès', 'grid', '/dashboard', [
                        $link('portal', 'Client portal', 'Portail client', 'shield', '/work/elcomware-studio/portal', 'Projects, reviews and support', 'Projets, validations et assistance'),
                        $link('team', 'Team workspace', 'Espace équipe', 'people', '/dashboard', 'Dashboard and operations', 'Tableau de bord et activités'),
                    ]),
                ]),
            ],
            'footer' => [
                $dir('foot-services', 'Services', 'Services', 'layers', '/services/', [
                    $link('foot-discover', 'Brand & identity', 'Marque et identité', 'compass', $discover),
                    $link('foot-develop', 'Websites, software & spaces', 'Sites, logiciels et espaces', 'layers', $develop),
                    $link('foot-deploy', 'Installation & training', 'Installation et formation', 'rocket', $deploy),
                    $link('foot-planner', 'Compare options', 'Comparer les offres', 'plans', '/pricing/'),
                    $link('foot-products', 'Our products', 'Nos produits', 'grid', '/products/'),
                ]),
                $dir('foot-studio', 'Studio', 'Studio', 'building', '/about/', [
                    $link('foot-about', 'About us', 'À propos', 'people', '/about/'),
                    $link('foot-work', 'Explore our work', 'Nos projets', 'folder', '/work/'),
                    $link('foot-journal', 'Studio journal', 'Journal du studio', 'pen', '/insights/'),
                    $link('foot-method', 'How we work', 'Notre méthode', 'compass', '/about/#method'),
                ]),
                $dir('foot-resources', 'Resources', 'Ressources', 'book', '/resources/', [
                    $link('foot-tools', 'Free tools', 'Outils gratuits', 'tool', '/resources/#tools'),
                    $link('foot-guides', 'Publications', 'Publications', 'booklet', '/resources/#publications'),
                    $link('foot-files', 'Free templates', 'Modèles gratuits', 'folder', '/resources/#templates'),
                    $link('foot-quiz', 'Identity discovery', 'Diagnostic d’identité', 'compass', '/discover/'),
                    $link('foot-paper', 'Letterhead designer', 'Créateur de papier à en-tête', 'palette', '/letterhead/'),
                ]),
                $dir('foot-access', 'Get in touch', 'Nous contacter', 'mail', '/contact/', [
                    $link('foot-contact', 'Start a project', 'Parler d’un projet', 'mail', '/contact/'),
                    $link('foot-portal', 'Client portal', 'Portail client', 'shield', '/work/elcomware-studio/portal'),
                    $link('foot-team', 'Team workspace', 'Espace équipe', 'grid', '/dashboard'),
                ]),
            ],
            'tagline' => $t('Building customised solutions that help people work better.', 'Des solutions sur mesure pour mieux travailler.'),
            'cta' => $link('cta', 'Start a project', 'Parler d’un projet', 'messages', '/contact/', 'What would make work easier for your team?', 'Comment faciliter le travail de votre équipe ?'),
        ];

        app(SaveMenuBuilder::class)->publish($organization, $actor, $site, $document);
    }
}
