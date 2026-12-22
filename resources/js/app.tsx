import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';
import type { ComponentType } from 'react';

const appName = import.meta.env.VITE_APP_NAME || 'Elcomware Workspace';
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

void createInertiaApp({
    resolve: async (name) => {
        const load = pages[name];
        if (!load) {
            throw new Error(`Inertia page not found: ${name}`);
        }

        return (await load()).default;
    },
    title: (title) =>
        title
            ? title.endsWith(' · Elcomware')
                ? title
                : `${title} - ${appName}`
            : appName,
    layout: (name) => {
        switch (true) {
            case name === 'welcome' ||
                name === 'publishing/public-page' ||
                name === 'auth/login' ||
                name.startsWith('site/') ||
                name === 'portal/home' ||
                name === 'portal/invitation' ||
                name === 'portal/project':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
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
