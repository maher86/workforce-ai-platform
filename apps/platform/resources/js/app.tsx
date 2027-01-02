import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';
import EmployeeLayout from '@/layouts/employee-layout';
import { initializeDeviceTransport } from '@/lib/android-identity';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';
initializeDeviceTransport();

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name.startsWith('employee/'):
                return EmployeeLayout;
            case name === 'welcome':
            case name === 'demo/tracking':
            case name.startsWith('workforce/'):
            case name.startsWith('platform/'):
            case name.startsWith('company/'):
            case name.startsWith('reports/'):
            case name.startsWith('insights/'):
            case name.startsWith('manager/'):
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
