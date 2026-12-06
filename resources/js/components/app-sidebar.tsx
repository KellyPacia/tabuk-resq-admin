import { Link, usePage } from '@inertiajs/react';
import {
    ChartColumn,
    FileWarning,
    Hospital,
    LayoutGrid,
    Megaphone,
    UserCog,
    Users,
} from 'lucide-react';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { TeamSwitcher } from '@/components/team-switcher';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const page = usePage();
    const dashboardUrl = page.props.currentTeam
        ? dashboard(page.props.currentTeam.slug)
        : '/';
    const incidentsUrl = page.props.currentTeam
        ? `/${page.props.currentTeam.slug}/incidents`
        : '/';
    const newReportUrl = page.props.currentTeam
        ? `/${page.props.currentTeam.slug}/incidents/create`
        : '/';
    const remarksUrl = page.props.currentTeam
        ? `/${page.props.currentTeam.slug}/remarks`
        : '/';
    const reportsUrl = page.props.currentTeam
        ? `/${page.props.currentTeam.slug}/reports`
        : '/';
    const respondersUrl = page.props.currentTeam
        ? `/${page.props.currentTeam.slug}/responders`
        : '/';
    const dutyUrl = page.props.currentTeam
        ? `/${page.props.currentTeam.slug}/duty`
        : '/';
    const applicationsUrl = page.props.currentTeam
        ? `/${page.props.currentTeam.slug}/responder-applications`
        : '/';
    const adminApprovalsUrl = page.props.currentTeam
        ? `/${page.props.currentTeam.slug}/admin-approvals`
        : '/';
    const hospitalsUrl = page.props.currentTeam
        ? `/${page.props.currentTeam.slug}/hospitals`
        : '/';
    const advisoriesUrl = page.props.currentTeam
        ? `/${page.props.currentTeam.slug}/advisories`
        : '/';
    const archivedAdvisoriesUrl = page.props.currentTeam
        ? `/${page.props.currentTeam.slug}/advisories/archived`
        : '/';
    const responseTimesUrl = page.props.currentTeam
        ? `/${page.props.currentTeam.slug}/analytics/response-times`
        : '/';
    const incidentTrendsUrl = page.props.currentTeam
        ? `/${page.props.currentTeam.slug}/analytics/incident-trends`
        : '/';

    const usersUrl = page.props.currentTeam
        ? `/${page.props.currentTeam.slug}/users`
        : '/';

    const mainNavItems: NavItem[] = [
        {
            title: 'TABUK RESQ',
            href: dashboardUrl,
            icon: LayoutGrid,
        },
        {
            title: 'Incident Reports',
            href: incidentsUrl,
            icon: FileWarning,
            children: [
                { title: 'All Incidents', href: incidentsUrl },
                { title: 'New Report', href: newReportUrl },
                { title: 'Remarks', href: remarksUrl },
            ],
        },
        {
            title: 'Responders & Duty',
            href: respondersUrl,
            icon: Users,
            children: [
                { title: 'Responders', href: respondersUrl },
                { title: 'On Duty', href: dutyUrl },
                {
                    title: 'Responder Applications',
                    href: applicationsUrl,
                    badge: Number(page.props.pendingResponderApplications ?? 0),
                },
                {
                    title: 'Admin Approvals',
                    href: adminApprovalsUrl,
                    badge: Number(page.props.pendingAdminApprovals ?? 0),
                },
            ],
        },
        {
            title: 'Hospitals & Ambulance',
            href: dashboardUrl,
            icon: Hospital,
            children: [{ title: 'Hospitals', href: hospitalsUrl }],
        },
        {
            title: 'Advisories',
            href: advisoriesUrl,
            icon: Megaphone,
            children: [
                { title: 'Active Advisories', href: advisoriesUrl },
                { title: 'Publish Advisory', href: `${advisoriesUrl}#publish` },
                { title: 'Archived', href: archivedAdvisoriesUrl },
            ],
        },
        {
            title: 'Analytics',
            href: responseTimesUrl,
            icon: ChartColumn,
            children: [
                { title: 'Response Times', href: responseTimesUrl },
                { title: 'Incident Trends', href: incidentTrendsUrl },
                { title: 'Reports', href: reportsUrl },
            ],
        },
        {
            title: 'Users and Roles',
            href: usersUrl,
            icon: UserCog,
        },
    ];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <Link href={dashboardUrl} prefetch className="brand group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:gap-0 group-data-[collapsible=icon]:p-2">
                    <img
                        src="/images/tabukresq-logo-dark.svg"
                        alt="TABUK RESQ logo"
                        className="brand-mark"
                    />
                    <div className="group-data-[collapsible=icon]:hidden">
                        <div className="brand-name">
                            TABUK <span>RESQ</span>
                        </div>
                        <div className="brand-sub">CDRRMO ADMIN</div>
                    </div>
                </Link>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <TeamSwitcher />
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
