import { Link, router, usePage } from '@inertiajs/react';
import { LogOut, Mail } from 'lucide-react';
import OwnerModuleShell from '@/layouts/owner-module-shell';
import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import type { BreadcrumbItem } from '@/types';

export default function AppLayout({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: React.ReactNode;
}) {
    const page = usePage();
    const { operator } = page.props;
    const isOwner =
        typeof operator === 'object' &&
        operator !== null &&
        'enabled' in operator &&
        operator.enabled === true;

    // The team mailbox is a standalone internal workspace, never the
    // owner administration shell or the general customer navigation.
    if (page.url.split('?')[0] === '/team/mail') {
        return (
            <div className="kmj-panel dark min-h-screen">
                <header className="border-border bg-background flex flex-wrap items-center justify-between gap-3 border-b px-4 py-3">
                    <Link
                        href="/team/mail"
                        className="flex items-center gap-2 text-sm font-bold"
                    >
                        <Mail className="size-5" aria-hidden="true" />
                        KMJ Staff Mailbox
                    </Link>
                    <Link
                        href="/logout"
                        method="post"
                        as="button"
                        onClick={() => router.flushAll()}
                        className="inline-flex min-h-10 items-center gap-2 rounded-lg border px-3 text-sm"
                        data-test="logout-button"
                    >
                        <LogOut className="size-4" aria-hidden="true" />
                        Log out
                    </Link>
                </header>
                <main id="staff-mail-main">{children}</main>
            </div>
        );
    }

    if (isOwner) {
        return <OwnerModuleShell>{children}</OwnerModuleShell>;
    }

    return (
        <AppLayoutTemplate breadcrumbs={breadcrumbs}>
            {children}
        </AppLayoutTemplate>
    );
}
