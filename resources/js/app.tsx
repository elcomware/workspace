import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import type { ComponentType } from 'react';

const appName = import.meta.env.VITE_APP_NAME || 'Elcomware';
const pageModules = import.meta.glob<{ default: ComponentType }>([
    './pages/**/*.tsx',
    '../../Modules/*/resources/js/Pages/**/*.tsx',
]);
const pages = Object.fromEntries(
    Object.entries(pageModules).map(([path, load]) => [
        path
            .replace(/^\.\/pages\//, '')
            .replace(/^\.\.\/\.\.\/Modules\/[^/]+\/resources\/js\/Pages\//, '')
            .replace(/\.tsx$/, ''),
        load,
    ]),
);

function shell(name: string) {
    if (
        name === 'welcome' ||
        name === 'publishing/public-page' ||
        name === 'auth/login' ||
        name.startsWith('site/') ||
        name === 'portal/home' ||
        name === 'portal/invitation' ||
        name === 'portal/project' ||
        name === 'portal/commerce-review' ||
        name === 'portal/commerce-guest' ||
        name === 'portal/commerce-orders' ||
        name === 'portal/commerce-payment' ||
        name === 'portal/commerce-receipt' ||
        name === 'portal/documents' ||
        name === 'portal/commerce-downloads' ||
        name === 'portal/commerce-generations' ||
        name.startsWith('portal/learning-')
    )
        return 'none';
    if (name.startsWith('auth/')) return 'auth';
    if (name.startsWith('settings/')) return 'settings';
    return 'workspace';
}

// Load the required shell before Inertia renders or hydrates. Imported
// component identities stay stable across pages, as with static imports.
let appLayout: typeof import('@/layouts/app-layout').default | undefined;
let authLayout: typeof import('@/layouts/auth-layout').default | undefined;
let settingsLayout:
    | typeof import('@/layouts/settings/layout').default
    | undefined;

async function loadShell(kind: ReturnType<typeof shell>) {
    if (kind === 'auth' && !authLayout)
        authLayout = (await import('@/layouts/auth-layout')).default;
    if (kind === 'workspace' || kind === 'settings') {
        await Promise.all([
            appLayout ||
                import('@/layouts/app-layout').then((m) => {
                    appLayout = m.default;
                }),
            kind !== 'settings' ||
                settingsLayout ||
                import('@/layouts/settings/layout').then((m) => {
                    settingsLayout = m.default;
                }),
        ]);
    }
}

void createInertiaApp({
    resolve: async (name) => {
        const load = pages[name];
        if (!load) {
            throw new Error(`Inertia page not found: ${name}`);
        }

        const [page] = await Promise.all([load(), loadShell(shell(name))]);
        return page.default;
    },
    title: (title) =>
        title
            ? title.endsWith(' · Elcomware')
                ? title
                : `${title} - ${appName}`
            : appName,
    layout: (name) => {
        switch (shell(name)) {
            case 'none':
                return null;
            case 'auth':
                return authLayout!;
            case 'settings':
                return [appLayout!, settingsLayout!];
            default:
                return appLayout!;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();
