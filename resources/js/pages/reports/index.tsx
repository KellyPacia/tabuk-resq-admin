import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { dashboard } from '@/routes';
import { generate, show } from '@/routes/reports';

type ReportRow = {
    id: number;
    title: string;
    type: string;
    period: string;
    incidents: number;
    patients: number;
    resolved: number;
    preparedBy: string | null;
    status: string;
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
    reports: Paginator<ReportRow>;
    stats: {
        total: number;
        approved: number;
        drafts: number;
    };
};

const STATUS_STYLES: Record<string, string> = {
    approved:
        'bg-green-100 text-green-800 dark:bg-green-500/20 dark:text-green-200',
    draft: 'bg-amber-100 text-amber-900 dark:bg-amber-500/20 dark:text-amber-100',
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

export default function Reports({ reports, stats }: Props) {
    const { currentTeam } = usePage<{ currentTeam: { slug: string } | null }>().props;
    const goToPage = (url: string | null) => {
        if (!url) {
            return;
        }

        router.get(url, {}, { preserveScroll: true, preserveState: true });
    };

    const [type, setType] = useState<'monthly' | 'annual'>('monthly');
    const [month, setMonth] = useState(new Date().getMonth() + 1);
    const [year, setYear] = useState(new Date().getFullYear());

    const generateReport = () => {
        router.post(
            generate.url({ current_team: currentTeam?.slug }),
            { type, month, year },
        );
    };

    return (
        <>
            <Head title="Reports" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Reports
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Monthly emergency response reports prepared for the
                            CDRRMO.
                        </p>
                    </div>
                    <Badge variant="outline">{stats.total} on file</Badge>
                </header>

                <section
                    className="grid gap-4 sm:grid-cols-3"
                    aria-label="Report figures"
                >
                    <SummaryCard
                        label="Total reports"
                        value={stats.total}
                        accent="border-t-[#14213D]"
                    />
                    <SummaryCard
                        label="Approved"
                        value={stats.approved}
                        accent="border-t-green-700"
                    />
                    <SummaryCard
                        label="Drafts"
                        value={stats.drafts}
                        accent="border-t-amber-600"
                    />
                </section>

                <Card className="gap-3 py-4">
                    <CardHeader>
                        <CardTitle className="text-base">
                            Generate report
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-wrap items-end gap-3">
                        <div className="flex flex-col gap-1">
                            <label className="text-xs text-muted-foreground">Type</label>
                            <select
                                value={type}
                                onChange={(e) =>
                                    setType(e.target.value as 'monthly' | 'annual')
                                }
                                className="rounded-md border border-border bg-background px-2 py-1 text-sm"
                            >
                                <option value="monthly">Monthly</option>
                                <option value="annual">Annual</option>
                            </select>
                        </div>
                        {type === 'monthly' && (
                            <div className="flex flex-col gap-1">
                                <label className="text-xs text-muted-foreground">
                                    Month
                                </label>
                                <select
                                    value={month}
                                    onChange={(e) =>
                                        setMonth(Number(e.target.value))
                                    }
                                    className="rounded-md border border-border bg-background px-2 py-1 text-sm"
                                >
                                    {Array.from({ length: 12 }, (_, i) => i + 1).map(
                                        (m) => (
                                            <option key={m} value={m}>
                                                {new Date(2020, m - 1).toLocaleString(
                                                    'default',
                                                    { month: 'long' },
                                                )}
                                            </option>
                                        ),
                                    )}
                                </select>
                            </div>
                        )}
                        <div className="flex flex-col gap-1">
                            <label className="text-xs text-muted-foreground">
                                Year
                            </label>
                            <input
                                type="number"
                                value={year}
                                onChange={(e) =>
                                    setYear(Number(e.target.value))
                                }
                                className="w-24 rounded-md border border-border bg-background px-2 py-1 text-sm"
                            />
                        </div>
                        <Button onClick={generateReport}>Generate</Button>
                    </CardContent>
                </Card>

                <Card className="gap-3 py-4">
                    <CardHeader>
                        <CardTitle className="text-base">
                            Monthly report table
                        </CardTitle>
                    </CardHeader>

                    <CardContent className="overflow-x-auto">
                        <table className="w-full min-w-[860px] text-sm">
                            <thead>
                                <tr className="text-left text-xs text-muted-foreground">
                                    <th className="py-2 pr-3 font-medium">
                                        Report
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Period
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Incidents
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Patients
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Resolved
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Prepared by
                                    </th>
                                    <th className="py-2 font-medium">Status</th>
                                    <th className="py-2 font-medium">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {reports.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No monthly reports have been
                                            prepared yet
                                        </td>
                                    </tr>
                                ) : (
                                    reports.data.map((report) => (
                                        <tr
                                            key={report.id}
                                            className="border-t border-border"
                                        >
                                            <td className="py-3 pr-3 align-top">
                                                <div className="font-medium">
                                                    {report.title}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {report.type}
                                                </div>
                                            </td>
                                            <td className="py-3 pr-3 align-top whitespace-nowrap">
                                                {report.period}
                                            </td>
                                            <td className="py-3 pr-3 align-top tabular-nums">
                                                {report.incidents}
                                            </td>
                                            <td className="py-3 pr-3 align-top tabular-nums">
                                                {report.patients}
                                            </td>
                                            <td className="py-3 pr-3 align-top tabular-nums">
                                                {report.resolved}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {report.preparedBy ?? '—'}
                                            </td>
                                            <td className="py-3 align-top">
                                                <span
                                                    className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium capitalize ${
                                                        STATUS_STYLES[
                                                            report.status
                                                        ] ??
                                                        'bg-muted text-muted-foreground'
                                                    }`}
                                                >
                                                    {report.status}
                                                </span>
                                            </td>
                                            <td className="py-3 align-top">
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        router.get(
                                                            show.url({
                                                                current_team:
                                                                    currentTeam?.slug,
                                                                report: report.id,
                                                            }),
                                                        )
                                                    }
                                                >
                                                    Open
                                                </Button>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>

                        <div className="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-3 text-sm">
                            <span className="text-muted-foreground">
                                {reports.total === 0
                                    ? 'No reports to show'
                                    : `Showing ${reports.from ?? 0}–${reports.to ?? 0} of ${reports.total}`}
                            </span>

                            <div className="flex items-center gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!reports.prev_page_url}
                                    onClick={() =>
                                        goToPage(reports.prev_page_url)
                                    }
                                >
                                    Previous
                                </Button>
                                <span className="text-muted-foreground">
                                    Page {reports.current_page} of{' '}
                                    {reports.last_page}
                                </span>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!reports.next_page_url}
                                    onClick={() =>
                                        goToPage(reports.next_page_url)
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

Reports.layout = (
    props: Props & { currentTeam?: { slug: string } | null },
) => ({
    breadcrumbs: [
        {
            title: 'TABUK RESQ',
            href: props.currentTeam ? dashboard(props.currentTeam.slug) : '/',
        },
        {
            title: 'Reports',
            href: props.currentTeam
                ? `/${props.currentTeam.slug}/reports`
                : '/',
        },
    ],
});
