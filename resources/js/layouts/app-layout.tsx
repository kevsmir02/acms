import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import MemberPortalLayout from '@/layouts/member-portal-layout';
import StaffWorkspaceLayout, {
    type StaffWorkspaceBreadcrumb,
    type StaffWorkspaceWidth,
} from '@/layouts/staff-workspace-layout';

interface AppLayoutProps {
    children: ReactNode;
    title: string;
    description?: string;
    actions?: ReactNode;
    breadcrumbs?: StaffWorkspaceBreadcrumb[];
    width?: StaffWorkspaceWidth;
}

export default function AppLayout({
    children,
    title,
    description,
    actions,
    breadcrumbs,
    width = 'standard',
}: AppLayoutProps) {
    const page = usePage();
    const currentPath = page.url.split('?')[0] ?? '';

    if (currentPath.startsWith('/staff')) {
        return (
            <StaffWorkspaceLayout
                title={title}
                description={description}
                actions={actions}
                breadcrumbs={breadcrumbs}
                width={width}
            >
                {children}
            </StaffWorkspaceLayout>
        );
    }

    return (
        <MemberPortalLayout
            title={title}
            description={description}
            actions={actions}
            breadcrumbs={breadcrumbs}
            width={width}
        >
            {children}
        </MemberPortalLayout>
    );
}
