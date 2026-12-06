import { Head } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatDateTime } from '@/lib/datetime';
import { dashboard } from '@/routes';

const TEAM_STATUS_LABELS: Record<string, string> = {
    available: 'Available',
    on_mission: 'On mission',
    off_duty: 'Off duty',
};

const TEAM_STATUS_STYLES: Record<string, string> = {
    available:
        'bg-green-100 text-green-800 dark:bg-green-500/20 dark:text-green-200',
    on_mission:
        'bg-amber-100 text-amber-900 dark:bg-amber-500/20 dark:text-amber-100',
    off_duty: 'bg-muted text-muted-foreground',
};

const AMBULANCE_STATUS_STYLES: Record<string, string> = {
    available:
        'bg-green-100 text-green-800 dark:bg-green-500/20 dark:text-green-200',
    on_mission:
        'bg-amber-100 text-amber-900 dark:bg-amber-500/20 dark:text-amber-100',
    maintenance:
        'bg-orange-100 text-orange-900 dark:bg-orange-500/20 dark:text-orange-100',
};

const INCIDENT_STATUS_LABELS: Record<string, string> = {
    dispatched: 'Dispatched',
    en_route: 'En route',
    on_scene: 'On scene',
    transported: 'Transported',
};

type TeamAvailability = {
    id: number;
    name: string;
    status: string;
    ambulance: string | null;
    plateNo: string | null;
    ambulanceStatus: string | null;
    currentIncident: {
        referenceNo: string;
        status: string;
        reportedAt: string | null;
    } | null;
    lastDispatch: string | null;
};

type Props = {
    teams: TeamAvailability[];
    stats: {
        available: number;
        onMission: number;
        offDuty: number;
        ambulancesAvailable: number;
    };
};

function SummaryCard({
    label,
    value,
    accent,
}: {
    label: string;
    value: number;
    accent: string;
}) {
    return (
        <Card className={`gap-1 border-t-4 py-4 ${accent}`}>
            <CardContent>
                <span className="text-[13px] text-muted-foreground">
                    {label}
                </span>
                <div className="text-3xl font-semibold tabular-nums">
                    {value}
                </div>
            </CardContent>
        </Card>
    );
}

export default function Availability({ teams, stats }: Props) {
    return (
        <>
            <Head title="Availability" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Availability
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Which teams and ambulances are free, deployed, or
                            off duty right now.
                        </p>
                    </div>
                    <Badge variant="outline">
                        {stats.ambulancesAvailable} ambulances free
                    </Badge>
                </header>

                <section
                    className="grid gap-4 sm:grid-cols-3"
                    aria-label="Availability figures"
                >
                    <SummaryCard
                        label="Teams available"
                        value={stats.available}
                        accent="border-t-green-700"
                    />
                    <SummaryCard
                        label="On mission"
                        value={stats.onMission}
                        accent="border-t-red-600"
                    />
                    <SummaryCard
                        label="Off duty"
                        value={stats.offDuty}
                        accent="border-t-[#14213D]"
                    />
                </section>

                <Card className="gap-3 py-4">
                    <CardHeader>
                        <CardTitle className="text-base">
                            Team and ambulance availability
                        </CardTitle>
                    </CardHeader>

                    <CardContent className="overflow-x-auto">
                        <table className="w-full min-w-[900px] text-sm">
                            <thead>
                                <tr className="text-left text-xs text-muted-foreground">
                                    <th className="py-2 pr-3 font-medium">
                                        Team
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Status
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Ambulance
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Ambulance status
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Current incident
                                    </th>
                                    <th className="py-2 font-medium">
                                        Last dispatch
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {teams.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={6}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No responder teams on file yet
                                        </td>
                                    </tr>
                                ) : (
                                    teams.map((team) => (
                                        <tr
                                            key={team.id}
                                            className="border-t border-border"
                                        >
                                            <td className="py-3 pr-3 align-top font-medium">
                                                {team.name}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                <span
                                                    className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium ${
                                                        TEAM_STATUS_STYLES[
                                                            team.status
                                                        ] ??
                                                        'bg-muted text-muted-foreground'
                                                    }`}
                                                >
                                                    {TEAM_STATUS_LABELS[
                                                        team.status
                                                    ] ?? team.status}
                                                </span>
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                <div>
                                                    {team.ambulance ?? '—'}
                                                </div>
                                                {team.plateNo && (
                                                    <div className="text-xs text-muted-foreground">
                                                        {team.plateNo}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {team.ambulanceStatus ? (
                                                    <span
                                                        className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium capitalize ${
                                                            AMBULANCE_STATUS_STYLES[
                                                                team
                                                                    .ambulanceStatus
                                                            ] ??
                                                            'bg-muted text-muted-foreground'
                                                        }`}
                                                    >
                                                        {team.ambulanceStatus.replace(
                                                            '_',
                                                            ' ',
                                                        )}
                                                    </span>
                                                ) : (
                                                    '—'
                                                )}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {team.currentIncident ? (
                                                    <>
                                                        <div className="font-medium">
                                                            {
                                                                team
                                                                    .currentIncident
                                                                    .referenceNo
                                                            }
                                                        </div>
                                                        <div className="text-xs text-muted-foreground">
                                                            {INCIDENT_STATUS_LABELS[
                                                                team
                                                                    .currentIncident
                                                                    .status
                                                            ] ??
                                                                team
                                                                    .currentIncident
                                                                    .status}
                                                            {team
                                                                .currentIncident
                                                                .reportedAt
                                                                ? ` · ${formatDateTime(team.currentIncident.reportedAt)}`
                                                                : ''}
                                                        </div>
                                                    </>
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        No active incident
                                                    </span>
                                                )}
                                            </td>
                                            <td className="py-3 align-top">
                                                {team.lastDispatch
                                                    ? formatDateTime(
                                                          team.lastDispatch,
                                                      )
                                                    : '—'}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

Availability.layout = (
    props: Props & { currentTeam?: { slug: string } | null },
) => ({
    breadcrumbs: [
        {
            title: 'TABUK RESQ',
            href: props.currentTeam ? dashboard(props.currentTeam.slug) : '/',
        },
        {
            title: 'Availability',
            href: props.currentTeam
                ? `/${props.currentTeam.slug}/availability`
                : '/',
        },
    ],
});
