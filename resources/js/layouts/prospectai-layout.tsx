import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Page } from '@/components/prospectai/ui';

/**
 * Thin wrapper for the automation/governance pages.
 * The app shell (sidebar, header, toasts) already comes from the persistent AppLayout set in app.tsx,
 * so this must NOT render another shell.
 */
export default function ProspectAiLayout({
    children,
    title,
}: {
    children: ReactNode;
    title: string;
}) {
    return (
        <>
            <Head title={title} />
            <Page>{children}</Page>
        </>
    );
}
