import { Head, router, usePage } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';

const TAG_STYLES: Record<string, string> = {
    red: 'bg-red-100 text-red-800 dark:bg-red-500/20 dark:text-red-200',
    yellow: 'bg-amber-100 text-amber-900 dark:bg-amber-500/20 dark:text-amber-100',
    green: 'bg-green-100 text-green-800 dark:bg-green-500/20 dark:text-green-200',
    black: 'bg-neutral-800 text-white',
};

type ResponseRow = {
    id: number;
    referenceNo: string | null;
    location: string | null;
    date: string | null;
    team: string | null;
    ambulance: string | null;
    callTime: string | null;
    arrivedTime: string | null;
    responseMinutes: number | null;
    withinTarget: boolean;
    tag: string | null;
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

type Filters = {
    search: string;
    team: string;
};

type Props = {
    reports: Paginator<ResponseRow>;
    filters: Filters;
    teams: { id: number; name: string }[];
    stats: {
        recorded: number;
        averageMinutes: number | null;
        fastestMinutes: number | null;
        slowestMinutes: number | null;
        withinTarget: number;
        targetMinutes: number;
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
                <div className="text-3xl font-semibold tabular-nums">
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

export default function ResponseTimes({
    reports,
    filters,
    teams,
    stats,
}: Props) {
    const { currentTeam } = usePage<{
        currentTeam: { slug: string } | null;
    }>().props;
    const [search, setSearch] = useState(filters.search);

    const basePath = currentTeam
        ? `/${currentTeam.slug}/analytics/response-times`
        : '/';

    const applyFilters = (overrides: Partial<Filters>) => {
        const next = { ...filters, search, ...overrides };
        const params = Object.fromEntries(
            Object.entries(next).filter(([, value]) => value !== ''),
        );

        router.get(basePath, params, {
            preserveScroll: true,
            preserveState: true,
            replace: true,
        });
    };

    const submitSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        applyFilters({});
    };

    const clearFilters = () => {
        setSearch('');
        router.get(
            basePath,
            {},
            { preserveScroll: true, preserveState: true, replace: true },
        );
    };

    const goToPage = (url: string | null) => {
        if (!url) {
            return;
        }

        router.get(url, {}, { preserveScroll: true, preserveState: true });
    };

    const hasFilters = filters.search !== '' || filters.team !== '';

    return (
        <>
            <Head title="Response Times" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <header>
                    <h1 className="text-2xl font-semibold tracking-tight">
                        Response Times
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Minutes from the emergency call to the team arriving on
                        scene, as recorded on patient care reports.
                    </p>
                </header>

                <section
                    className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"
                    aria-label="Response time figures"
                >
                    <SummaryCard
                        label="Calls measured"
                        value={stats.recorded}
                        accent="border-t-[#14213D]"
                    />
                    <SummaryCard
                        label="Average response"
                        value={
                            stats.averageMinutes === null
                                ? '—'
                                : `${stats.averageMinutes} min`
                        }
                        accent="border-t-blue-700"
                    />
                    <SummaryCard
                        label="Fastest"
                        value={
                            stats.fastestMinutes === null
                                ? '—'
                                : `${stats.fastestMinutes} min`
                        }
                        accent="border-t-green-700"
                    />
                    <SummaryCard
                        label={`Within ${stats.targetMinutes} min`}
                        value={stats.withinTarget}
                        hint={`Slowest ${stats.slowestMinutes ?? '—'} min`}
                        accent="border-t-amber-600"
                    />
                </section>

                <Card className="gap-3 py-4">
                    <CardHeader className="flex-col gap-3 md:flex-row md:items-end md:justify-between">
                        <CardTitle className="text-base">
                            Response time table
                        </CardTitle>

                        <form
                            className="flex flex-wrap items-center gap-2"
                            onSubmit={submitSearch}
                        >
                            <div className="relative">
                                <Search
                                    aria-hidden="true"
                                    className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    className="w-60 pl-8"
                                    placeholder="Reference or location"
                                    aria-label="Search response times"
                                />
                            </div>

                            <select
                                value={filters.team}
                                onChange={(event) =>
                                    applyFilters({ team: event.target.value })
                                }
                                className="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                                aria-label="Filter by team"
                            >
                                <option value="">All teams</option>
                                {teams.map((team) => (
                                    <option key={team.id} value={team.id}>
                                        {team.name}
                                    </option>
                                ))}
                            </select>

                            <Button type="submit" variant="outline">
                                Search
                            </Button>

                            {hasFilters && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={clearFilters}
                                >
                                    Clear
                                </Button>
                            )}
                        </form>
                    </CardHeader>

                    <CardContent className="overflow-x-auto">
                        <table className="w-full min-w-[960px] text-sm">
                            <thead>
                                <tr className="text-left text-xs text-muted-foreground">
                                    <th className="py-2 pr-3 font-medium">
                                        Incident
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Date
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Team
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Ambulance
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Call
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        On scene
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Response
                                    </th>
                                    <th className="py-2 font-medium">Tag</th>
                                </tr>
                            </thead>
                            <tbody>
                                {reports.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={8}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No response times recorded yet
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
                                                    {report.referenceNo ?? '—'}
                                                </div>
                                                {report.location && (
                                                    <div className="text-xs text-muted-foreground">
                                                        {report.location}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {report.date ?? '—'}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {report.team ?? '—'}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {report.ambulance ?? '—'}
                                            </td>
                                            <td className="py-3 pr-3 align-top tabular-nums">
                                                {report.callTime ?? '—'}
                                            </td>
                                            <td className="py-3 pr-3 align-top tabular-nums">
                                                {report.arrivedTime ?? '—'}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {report.responseMinutes ===
                                                null ? (
                                                    '—'
                                                ) : (
                                                    <span
                                                        className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium tabular-nums ${
                                                            report.withinTarget
                                                                ? 'bg-green-100 text-green-800 dark:bg-green-500/20 dark:text-green-200'
                                                                : 'bg-red-100 text-red-800 dark:bg-red-500/20 dark:text-red-200'
                                                        }`}
                                                    >
                                                        {report.responseMinutes}{' '}
                                                        min
                                                    </span>
                                                )}
                                            </td>
                                            <td className="py-3 align-top">
                                                {report.tag ? (
                                                    <span
                                                        className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium capitalize ${
                                                            TAG_STYLES[
                                                                report.tag
                                                            ] ??
                                                            'bg-muted text-muted-foreground'
                                                        }`}
                                                    >
                                                        {report.tag}
                                                    </span>
                                                ) : (
                                                    '—'
                                                )}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>

                        <div className="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-3 text-sm">
                            <span className="text-muted-foreground">
                                {reports.total === 0
                                    ? 'No calls to show'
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

ResponseTimes.layout = (
    props: Props & { currentTeam?: { slug: string } | null },
) => ({
    breadcrumbs: [
        {
            title: 'TABUK RESQ',
            href: props.currentTeam ? dashboard(props.currentTeam.slug) : '/',
        },
        {
            title: 'Response Times',
            href: props.currentTeam
                ? `/${props.currentTeam.slug}/analytics/response-times`
                : '/',
        },
    ],
});
