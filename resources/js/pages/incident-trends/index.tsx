import { Head, router, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { dashboard } from '@/routes';

type MonthRow = {
    period: string;
    total: number;
    resolved: number;
    active: number;
    sos: number;
    patients: number;
    topBarangay: string | null;
    topAccidentType: string | null;
};

type Props = {
    months: MonthRow[];
    filters: {
        year: string;
    };
    years: string[];
    stats: {
        total: number;
        months: number;
        averagePerMonth: number | null;
        busiestMonth: string | null;
        busiestCount: number | null;
        resolved: number;
    };
};

function SummaryCard({
    label,
    value,
    hint,
    accent,
}: {
    label: string;
    value: number | string;
    hint?: string;
    accent: string;
}) {
    return (
        <Card className={`gap-1 border-t-4 py-4 ${accent}`}>
            <CardContent>
                <span className="text-[13px] text-muted-foreground">
                    {label}
                </span>
                <div className="text-2xl font-semibold tabular-nums">
                    {value}
                </div>
                {hint && (
                    <span className="text-xs text-muted-foreground">
                        {hint}
                    </span>
                )}
            </CardContent>
        </Card>
    );
}

export default function IncidentTrends({
    months,
    filters,
    years,
    stats,
}: Props) {
    const { currentTeam } = usePage<{
        currentTeam: { slug: string } | null;
    }>().props;

    const basePath = currentTeam
        ? `/${currentTeam.slug}/analytics/incident-trends`
        : '/';

    const filterByYear = (year: string) => {
        router.get(basePath, year === '' ? {} : { year }, {
            preserveScroll: true,
            preserveState: true,
            replace: true,
        });
    };

    return (
        <>
            <Head title="Incident Trends" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Incident Trends
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Incident reports grouped by month, with the barangay
                            and accident type that drove each month.
                        </p>
                    </div>

                    <select
                        value={filters.year}
                        onChange={(event) => filterByYear(event.target.value)}
                        className="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                        aria-label="Filter by year"
                    >
                        <option value="">All years</option>
                        {years.map((year) => (
                            <option key={year} value={year}>
                                {year}
                            </option>
                        ))}
                    </select>
                </header>

                <section
                    className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"
                    aria-label="Trend figures"
                >
                    <SummaryCard
                        label="Incidents"
                        value={stats.total}
                        hint={`${stats.resolved} resolved`}
                        accent="border-t-[#14213D]"
                    />
                    <SummaryCard
                        label="Months covered"
                        value={stats.months}
                        accent="border-t-blue-700"
                    />
                    <SummaryCard
                        label="Average per month"
                        value={stats.averagePerMonth ?? '—'}
                        accent="border-t-green-700"
                    />
                    <SummaryCard
                        label="Busiest month"
                        value={stats.busiestMonth ?? '—'}
                        hint={
                            stats.busiestCount === null
                                ? undefined
                                : `${stats.busiestCount} incidents`
                        }
                        accent="border-t-red-600"
                    />
                </section>

                <Card className="gap-3 py-4">
                    <CardHeader>
                        <CardTitle className="text-base">
                            Monthly incident table
                        </CardTitle>
                    </CardHeader>

                    <CardContent className="overflow-x-auto">
                        <table className="w-full min-w-[920px] text-sm">
                            <thead>
                                <tr className="text-left text-xs text-muted-foreground">
                                    <th className="py-2 pr-3 font-medium">
                                        Month
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Incidents
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Resolved
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Active
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        SOS
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Patients
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Top barangay
                                    </th>
                                    <th className="py-2 font-medium">
                                        Top accident type
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {months.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={8}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No incidents recorded for this
                                            period
                                        </td>
                                    </tr>
                                ) : (
                                    months.map((month) => (
                                        <tr
                                            key={month.period}
                                            className="border-t border-border"
                                        >
                                            <td className="py-3 pr-3 align-top font-medium">
                                                {month.period}
                                            </td>
                                            <td className="py-3 pr-3 align-top tabular-nums">
                                                {month.total}
                                            </td>
                                            <td className="py-3 pr-3 align-top tabular-nums">
                                                {month.resolved}
                                            </td>
                                            <td className="py-3 pr-3 align-top tabular-nums">
                                                {month.active}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {month.sos > 0 ? (
                                                    <span className="inline-flex rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800 dark:bg-red-500/20 dark:text-red-200">
                                                        {month.sos}
                                                    </span>
                                                ) : (
                                                    '0'
                                                )}
                                            </td>
                                            <td className="py-3 pr-3 align-top tabular-nums">
                                                {month.patients}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {month.topBarangay ?? '—'}
                                            </td>
                                            <td className="py-3 align-top">
                                                {month.topAccidentType ?? '—'}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>

                        <div className="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-3 text-sm">
                            <span className="text-muted-foreground">
                                {months.length === 0
                                    ? 'No months to show'
                                    : `${months.length} month${months.length === 1 ? '' : 's'} of records`}
                            </span>

                            <Button
                                variant="outline"
                                size="sm"
                                disabled={filters.year === ''}
                                onClick={() => filterByYear('')}
                            >
                                Reset year
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

IncidentTrends.layout = (
    props: Props & { currentTeam?: { slug: string } | null },
) => ({
    breadcrumbs: [
        {
            title: 'TABUK RESQ',
            href: props.currentTeam ? dashboard(props.currentTeam.slug) : '/',
        },
        {
            title: 'Incident Trends',
            href: props.currentTeam
                ? `/${props.currentTeam.slug}/analytics/incident-trends`
                : '/',
        },
    ],
});
