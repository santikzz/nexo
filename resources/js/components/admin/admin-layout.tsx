
import { SharedData, type BreadcrumbItem } from '@/types';
import { Head, usePage } from '@inertiajs/react';
import { cn } from "@/lib/utils";
import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { CommandPalette } from '@/components/command-palette/command-palette';
import { ProjectNav } from '@/components/project-nav';
import toast, { Toaster } from 'react-hot-toast';
import { useEffect } from 'react';

interface AdminLayoutProps {
    children: React.ReactNode;
    className?: string;
    title?: string;
    breadcrumbs?: BreadcrumbItem[];
}

export const AdminLayout = ({
    children,
    className = '',
    title = 'Dashboard',
    breadcrumbs = [],
}: AdminLayoutProps) => {

    const { props: { flash, errors } } = usePage<SharedData>()

    useEffect(() => {
        // flash keys are either namespaced ("vault:created") or "resource.action",
        // which lives under the toast namespace
        const message = (key: string) => t(key.includes(':') ? key : `toast:${key}`, { defaultValue: key });
        if (flash.success) toast.success(message(flash.success));
        if (flash.error) toast.error(message(flash.error));
        if (errors) {
            Object.values(errors).forEach((errorMsg) => {
                toast.error(errorMsg as string);
            });
        }
    }, [flash]);

    const TOASTER_STYLE = {
        background: 'var(--color-background)',
        color: 'var(--color-foreground)',
    };

    return (
        <>
            <Head title={title} />
            <Toaster
                position="bottom-right"
                reverseOrder={false}
                toastOptions={{
                    style: TOASTER_STYLE,
                }}
            />
            <CommandPalette />
            <AppShell variant="sidebar">
                <AppSidebar />
                <AppContent variant="sidebar" className="overflow-x-hidden">
                    <AppSidebarHeader breadcrumbs={breadcrumbs} />
                    <ProjectNav />
                    <main className={cn("flex h-full flex-1 flex-col gap-4 p-4 overflow-x-auto md:px-6 md:py-5", className)}>
                        {/* {navigating ? <PageSkeleton /> : children} */}
                        {children}
                    </main>
                </AppContent>
            </AppShell>
        </>
    );
}
