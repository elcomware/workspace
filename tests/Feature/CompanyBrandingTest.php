<?php

use Tests\TestCase;

uses(TestCase::class);
it('keeps the customer-facing Elcomware name in new installation defaults', function (): void {
    expect(file_get_contents(base_path('.env.example')))
        ->toContain('APP_NAME="Elcomware"')
        ->toContain('MAIL_FROM_NAME="${APP_NAME}"')
        ->toContain('VITE_APP_NAME="${APP_NAME}"');
    expect(file_get_contents(config_path('app.php')))->toContain("env('APP_NAME', 'Elcomware')");
    expect(file_get_contents(config_path('mail.php')))->toContain("env('MAIL_FROM_NAME', env('APP_NAME', 'Elcomware'))");
    expect(file_get_contents(resource_path('js/app.tsx')))->toContain("VITE_APP_NAME || 'Elcomware'");
});

it('keeps role context separate from the company name in the login, navigation and printed report', function (): void {
    $login = file_get_contents(resource_path('js/pages/auth/login.tsx'));
    expect($login)->toContain('Client sign-in', 'Team sign-in')
        ->not->toContain("Elcomware {client ? 'Clients' : 'Workspace'}");
    expect(file_get_contents(resource_path('js/components/workspace/staff-navigation.ts')))
        ->toContain("heading: t('Elcomware')")
        ->not->toContain("heading: t('Elcomware Workspace')");
    expect(file_get_contents(base_path('Modules/Finance/resources/js/Components/finance/ManagementReportPrint.tsx')))
        ->toContain('>Elcomware</p>')
        ->not->toContain('Elcomware Workspace');
});
