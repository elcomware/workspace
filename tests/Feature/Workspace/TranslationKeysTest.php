<?php

use App\Support\CmsPreviewTranslations;
use App\Support\JurisdictionLabels;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\File;

it('ships English and French for the words on the converted screens', function () {
    $root = base_path();
    $paths = [
        $root.'/Modules/Access/resources/js/Pages/access/entities.tsx',
        $root.'/Modules/Access/resources/js/Pages/access/index.tsx',
        $root.'/Modules/Access/resources/js/Components/desk/SettingsDesk.tsx',
        $root.'/Modules/Access/resources/js/Pages/access/numbering.tsx',
        $root.'/Modules/Finance/resources/js/Pages/finance/index.tsx',
        $root.'/Modules/Finance/resources/js/Components/finance/FinanceFrame.tsx',
        $root.'/Modules/Finance/resources/js/Components/finance/TrialBalanceSection.tsx',
        $root.'/Modules/Finance/resources/js/Components/finance/ChartSection.tsx',
        $root.'/Modules/Portal/resources/js/Components/ClientShell.tsx',
        $root.'/Modules/Portal/resources/js/Components/billingDocument.ts',
        $root.'/Modules/Portal/resources/js/Components/project/InvoicePreview.tsx',
        $root.'/Modules/Portal/resources/js/Components/project/InvoicesView.tsx',
        $root.'/Modules/Portal/resources/js/Components/overview/ProjectOverview.tsx',
        $root.'/resources/js/components/workspace/staff-navigation.ts',
        $root.'/resources/js/pages/settings/sessions.tsx',
        $root.'/app/Http/Controllers/Settings/SessionsController.php',
        $root.'/Modules/Publishing/resources/js/Components/pages/pages-screen.tsx',
        $root.'/Modules/Publishing/resources/js/Components/menus/menus-screen.tsx',
        $root.'/Modules/Publishing/resources/js/Components/menus/contact-fields.tsx',
        $root.'/Modules/Integrations/resources/js/Pages/integrations/index.tsx',
        $root.'/Modules/Integrations/app/Http/Controllers/IntegrationsController.php',
        $root.'/Modules/Strategy/resources/js/Pages/strategy/b4w-company-scorecard.tsx',
        $root.'/Modules/Strategy/resources/js/Components/strategy/KpiDetailPanel.tsx',
        $root.'/Modules/Delivery/resources/js/Components/home/Templates.tsx',
        $root.'/Modules/Delivery/resources/js/Components/home/Charter.tsx',
        $root.'/Modules/Delivery/resources/js/Components/home/Wizard.tsx',
        $root.'/Modules/People/resources/js/Pages/people/index.tsx',
        $root.'/Modules/People/resources/js/Components/people/PeopleDesk.tsx',
        $root.'/Modules/People/resources/js/Components/people/TeamDesk.tsx',
        $root.'/Modules/People/resources/js/Components/people/Careers.tsx',
        $root.'/Modules/People/resources/js/Components/people/Hiring.tsx',
        $root.'/Modules/Finance/resources/js/Components/finance/PeriodsSection.tsx',
        $root.'/Modules/Communications/resources/js/Pages/communications/index.tsx',
        $root.'/resources/js/components/design-system/DataTable.tsx',
        $root.'/resources/js/components/design-system/CollapsibleTree.tsx',
        $root.'/resources/js/components/design-system/CMS.tsx',
        $root.'/resources/js/components/design-system/BoardCards.tsx',
        $root.'/resources/js/components/design-system/charts.tsx',
        $root.'/resources/js/components/design-system/RichEditor.tsx',
        $root.'/resources/js/components/design-system/PreviewFrame.tsx',
        $root.'/resources/js/components/design-system/ZoomControl.tsx',
        $root.'/resources/js/components/design-system/DateField.tsx',
        $root.'/app/Support/JurisdictionLabels.php',
        $root.'/app/Support/Numbering/NumberPattern.php',
        $root.'/app/Support/Numbering/NumberingSchemes.php',
        $root.'/resources/js/components/workspace/workspace-shell.tsx',
        $root.'/resources/js/components/user-menu-content.tsx',
        ...(glob($root.'/Modules/Access/resources/js/Components/access/*.{ts,tsx}', GLOB_BRACE) ?: []),
        ...(glob($root.'/Modules/Jurisdictions/resources/js/Components/jurisdictions/*.{ts,tsx}', GLOB_BRACE) ?: []),
        $root.'/Modules/Jurisdictions/resources/js/Pages/jurisdictions/index.tsx',
        $root.'/Modules/Strategy/resources/js/Pages/strategy/index.tsx',
        $root.'/Modules/Strategy/resources/js/Components/strategy/StatusPill.tsx',
        $root.'/Modules/Strategy/resources/js/Components/strategy/types.ts',
        $root.'/Modules/Strategy/resources/js/Components/strategy/OverviewSection.tsx',
    ];
    $en = File::json(lang_path('en.json'));
    $fr = File::json(lang_path('fr.json'));
    $missing = [];
    $count = 0;

    foreach ($paths as $path) {
        preg_match_all(<<<'REGEX'
/(?<![\w.])(?:t|tc|msg|__)\(\s*(?:"((?:\\.|[^"\\])*)"|'((?:\\.|[^'\\])*)')/
REGEX, File::get($path), $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        foreach ($matches as [, $doubleQuoted, $singleQuoted]) {
            $key = $doubleQuoted !== null
                ? json_decode('"'.$doubleQuoted.'"', true, flags: JSON_THROW_ON_ERROR)
                : str_replace(["\\'", '\\\\'], ["'", '\\'], $singleQuoted ?? '');
            $count++;
            if (! is_string($key) || ! isset($en[$key], $fr[$key]) || $en[$key] === '' || $fr[$key] === '') {
                $missing[] = basename($path).': '.(is_string($key) ? $key : '[invalid key]');
            }
        }
    }

    expect($count)->toBeGreaterThan(100);
    expect($missing)->toBe([]);
    expect(array_keys($fr))->toBe(array_keys($en));
});

it('localizes configured builder template labels separately from authored copy', function () {
    $en = File::json(lang_path('en.json'));
    $fr = File::json(lang_path('fr.json'));
    foreach (['Opening carousel', 'Service shortcuts', 'Our story', 'Our services', 'Free tools', 'Latest articles', 'Offer planner', 'Interactive tools', 'Identity profile', 'Workflow map', 'Launch checklist', 'Journal link', 'Identity questionnaire', 'Interactive planner', 'Designer', 'Service catalogue', 'Project gallery', 'Our method', 'Open positions and applications', 'Joining the team', 'Article list', 'Project form', 'Return to the form', 'Test briefs', 'Downloads', 'Browser settings', 'Section'] as $key) {
        expect($en[$key] ?? null)->toBe($key)->and($fr[$key] ?? null)->toBeString()->not->toBe('');
    }
    expect($fr['Opening carousel'])->toBe('Carrousel d’accueil')
        ->and($fr['Service shortcuts'])->not->toBe('Service shortcuts');
});

it('localizes the shipped reference labels without translating a custom name or source title', function () {
    $originalLocale = App::currentLocale();

    try {
        App::setLocale('fr');
        expect(JurisdictionLabels::pack('The Gambia'))->toBe('Gambie')
            ->and(JurisdictionLabels::pack('Guinea'))->toBe('Guinée')
            ->and(JurisdictionLabels::pack('Custom country label'))->toBe('Custom country label')
            ->and(JurisdictionLabels::source('Official source title — to be verified'))
            ->toBe('Official source title — à vérifier');

        App::setLocale('en');
        expect(JurisdictionLabels::rule('VAT_STANDARD', 'TVA (taux normal)'))->toBe('VAT (standard rate)')
            ->and(JurisdictionLabels::rule('VAT_RETURN', 'Déclaration de TVA'))->toBe('VAT return')
            ->and(JurisdictionLabels::rule('CUSTOM', 'Déclaration de TVA'))->toBe('Déclaration de TVA');
    } finally {
        App::setLocale($originalLocale);
    }
});

it('keeps the trial balance empty-state instruction aligned with the checkbox label', function () {
    foreach (['en', 'fr'] as $locale) {
        $catalog = File::json(lang_path($locale.'.json'));
        expect($catalog['No account has activity yet. Turn off “Hide empty accounts” to see the whole chart.'])->toContain($catalog['Hide empty accounts']);
    }
});

it('localizes shared content editor controls and validation messages', function () {
    $source = file_get_contents(resource_path('js/components/design-system/CMS.tsx'));
    expect($source)->toContain("t('Summary')", "t('Draft and publication help')", "'Complete the :field in :language before publishing.'", "'Remove this content from the site and keep your edits as a draft?'");
    expect($source)->not->toContain('aria-label="Preview source"', "'Complete the ' +");
});

it('ships only a small canonical target-language preview map for the shared editor', function () {
    $preview = CmsPreviewTranslations::both();
    expect($preview['en'])->toHaveCount(7)
        ->and($preview['fr'])->toHaveCount(7)
        ->and($preview['en']['Untitled'])->toBe('Untitled')
        ->and($preview['fr']['Untitled'])->toBe('Sans titre')
        ->and($preview['fr']['Studio journal'])->toBe('Journal du studio')
        ->and($preview['fr'])->not->toHaveKey('Trial balance');
});
