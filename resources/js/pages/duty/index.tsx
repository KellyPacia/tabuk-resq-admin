import { Head, router, usePage, usePoll } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatDateTime } from '@/lib/datetime';
import { dashboard } from '@/routes';

type StaffRow = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    role: string;
    barangay: string | null;
    onDuty: boolean;
    dutyStatus: string;
    dutyStartedAt: string | null;
    reportsFiled: number;
};

type Paginator<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Props = {
    staff: Paginator<StaffRow>;
    stats: {
        total: number;
        onDuty: number;
        offDuty: number;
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

export default function Duty({ staff, stats }: Props) {
    usePoll(10000, { preserveScroll: true, preserveState: true });
    const { currentTeam } = usePage<{
        currentTeam: { slug: string } | null;
    }>().props;

    const goToPage = (url: string | null) => {
        if (!url) {
            return;
        }

        router.get(url, {}, { preserveScroll: true, preserveState: true });
    };

    const toggleDuty = (row: StaffRow) => {
        if (!currentTeam) {
            return;
        }

        router.patch(
            `/${currentTeam.slug}/duty/${row.id}`,
            {},
            { preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="On Duty" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            On Duty
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            As administrator you dispatch the team. Only
                            responders can be on duty, and incidents are
                            dispatched to whoever is on duty right now.
                        </p>
                    </div>
                    <Badge variant="outline">{stats.onDuty} on duty</Badge>
                </header>

                <section
                    className="grid gap-4 sm:grid-cols-3"
                    aria-label="Duty figures"
                >
                    <SummaryCard
                        label="On duty"
                        value={stats.onDuty}
                        accent="border-t-green-700"
                    />
                    <SummaryCard
                        label="Off duty"
                        value={stats.offDuty}
                        accent="border-t-[#14213D]"
                    />
                    <SummaryCard
                        label="Staff accounts"
                        value={stats.total}
                        accent="border-t-blue-700"
                    />
                </section>

                <Card className="gap-3 py-4">
                    <CardHeader>
                        <CardTitle className="text-base">Duty roster</CardTitle>
                    </CardHeader>

                    <CardContent className="overflow-x-auto">
                        <table className="w-full min-w-[880px] text-sm">
                            <thead>
                                <tr className="text-left text-xs text-muted-foreground">
                                    <th className="py-2 pr-3 font-medium">
                                        Staff
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Role
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Barangay
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Duty status
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        On duty since
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Reports filed
                                    </th>
                                    <th className="py-2 font-medium">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {staff.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No staff accounts on file yet
                                        </td>
                                    </tr>
                                ) : (
                                    staff.data.map((row) => (
                                        <tr
                                            key={row.id}
                                            className="border-t border-border"
                                        >
                                            <td className="py-3 pr-3 align-top">
                                                <div className="font-medium">
                                                    {row.name}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {row.email}
                                                </div>
                                            </td>
                                            <td className="py-3 pr-3 align-top capitalize">
                                                {row.role}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {row.barangay ?? '—'}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                <span
                                                    className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium ${
                                                        row.dutyStatus === 'available'
                                                            ? 'bg-green-100 text-green-800 dark:bg-green-500/20 dark:text-green-200'
                                                            : row.dutyStatus === 'on_mission'
                                                              ? 'bg-orange-100 text-orange-900 dark:bg-orange-500/20 dark:text-orange-100'
                                                              : 'bg-muted text-muted-foreground'
                                                    }`}
                                                >
                                                    {row.dutyStatus === 'available'
                                                        ? 'Available'
                                                        : row.dutyStatus === 'on_mission'
                                                          ? 'On mission'
                                                          : 'Off duty'}
                                                </span>
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {row.dutyStartedAt
                                                    ? formatDateTime(
                                                          row.dutyStartedAt,
                                                      )
                                                    : '—'}
                                            </td>
                                            <td className="py-3 pr-3 align-top tabular-nums">
                                                {row.reportsFiled}
                                            </td>
                                            <td className="py-3 align-top">
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        toggleDuty(row)
                                                    }
                                                >
                                                    {row.onDuty
                                                        ? 'Go off duty'
                                                        : 'Go on duty'}
                                                </Button>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>

                        <div className="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-3 text-sm">
                            <span className="text-muted-foreground">
                                {staff.total === 0
                                    ? 'No staff to show'
                                    : `Showing ${staff.from ?? 0}–${staff.to ?? 0} of ${staff.total}`}
                            </span>

                            <div className="flex items-center gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!staff.prev_page_url}
                                    onClick={() =>
                                        goToPage(staff.prev_page_url)
                                    }
                                >
                                    Previous
                                </Button>
                                <span className="text-muted-foreground">
                                    Page {staff.current_page} of{' '}
                                    {staff.last_page}
                                </span>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!staff.next_page_url}
                                    onClick={() =>
                                        goToPage(staff.next_page_url)
                                    }
                                >
                                    Next
                                </Button>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

Duty.layout = (props: Props & { currentTeam?: { slug: string } | null }) => ({
    breadcrumbs: [
        {
            title: 'TABUK RESQ',
            href: props.currentTeam ? dashboard(props.currentTeam.slug) : '/',
        },
        {
            title: 'On Duty',
            href: props.currentTeam ? `/${props.currentTeam.slug}/duty` : '/',
        },
    ],
});
