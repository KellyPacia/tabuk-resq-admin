import { Head, router, usePage } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';

const TAG_LABELS: Record<string, string> = {
    red: 'Red tag',
    yellow: 'Yellow tag',
    green: 'Green tag',
    black: 'Black tag',
};

const TAG_STYLES: Record<string, string> = {
    red: 'bg-red-100 text-red-800 dark:bg-red-500/20 dark:text-red-200',
    yellow: 'bg-amber-100 text-amber-900 dark:bg-amber-500/20 dark:text-amber-100',
    green: 'bg-green-100 text-green-800 dark:bg-green-500/20 dark:text-green-200',
    black: 'bg-neutral-200 text-neutral-800 dark:bg-neutral-500/20 dark:text-neutral-200',
};

const CONDITION_LABELS: Record<string, string> = {
    critical: 'Critical',
    stable: 'Stable',
    'walk-in': 'Walk-in',
};

type RemarkRow = {
    id: number;
    patientName: string;
    age: number | null;
    gender: string | null;
    condition: string | null;
    referenceNo: string | null;
    location: string | null;
    incidentDate: string | null;
    team: string | null;
    tag: string | null;
    remarks: string;
    refusedEvaluation: boolean;
    refusedTreatment: boolean;
    refusedTransport: boolean;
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
    tag: string;
};

type Props = {
    remarks: Paginator<RemarkRow>;
    filters: Filters;
    tags: string[];
    stats: {
        total: number;
        incidents: number;
        refusals: number;
    };
};

function SummaryCard({
    label,
    value,
    accent,
}: {
    label: string;
    value: number | string;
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

export default function Remarks({ remarks, filters, tags, stats }: Props) {
    const { currentTeam } = usePage<{
        currentTeam: { slug: string } | null;
    }>().props;
    const [search, setSearch] = useState(filters.search);

    const remarksPath = currentTeam ? `/${currentTeam.slug}/remarks` : '/';

    const applyFilters = (overrides: Partial<Filters>) => {
        const next = { ...filters, search, ...overrides };
        const params = Object.fromEntries(
            Object.entries(next).filter(([, value]) => value !== ''),
        );

        router.get(remarksPath, params, {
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
            remarksPath,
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

    const hasFilters = filters.search !== '' || filters.tag !== '';

    return (
        <>
            <Head title="Remarks" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Remarks
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Notes duty crews recorded for each patient, newest
                            first.
                        </p>
                    </div>
                    <Badge variant="outline">{stats.total} on file</Badge>
                </header>

                <section
                    className="grid gap-4 sm:grid-cols-3"
                    aria-label="Remarks figures"
                >
                    <SummaryCard
                        label="Remarks on file"
                        value={stats.total}
                        accent="border-t-[#14213D]"
                    />
                    <SummaryCard
                        label="Incidents covered"
                        value={stats.incidents}
                        accent="border-t-sky-700"
                    />
                    <SummaryCard
                        label="Refusals recorded"
                        value={stats.refusals}
                        accent="border-t-amber-600"
                    />
                </section>

                <Card className="gap-3 py-4">
                    <CardHeader className="flex-col gap-3 md:flex-row md:items-end md:justify-between">
                        <CardTitle className="text-base">
                            Patient remarks table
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
                                    placeholder="Patient, reference, team"
                                    aria-label="Search remarks"
                                />
                            </div>

                            <select
                                value={filters.tag}
                                onChange={(event) =>
                                    applyFilters({ tag: event.target.value })
                                }
                                className="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                                aria-label="Filter by triage tag"
                            >
                                <option value="">All tags</option>
                                {tags.map((tag) => (
                                    <option key={tag} value={tag}>
                                        {TAG_LABELS[tag] ?? tag}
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
                                        Patient
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Reference
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Team
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Tag
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Consent
                                    </th>
                                    <th className="py-2 font-medium">
                                        Remarks
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {remarks.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={6}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No remarks match these filters
                                        </td>
                                    </tr>
                                ) : (
                                    remarks.data.map((remark) => (
                                        <tr
                                            key={remark.id}
                                            className="border-t border-border align-top"
                                        >
                                            <td className="py-3 pr-3">
                                                <div className="font-medium">
                                                    {remark.patientName}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {[
                                                        remark.age
                                                            ? `${remark.age} yrs`
                                                            : null,
                                                        remark.gender,
                                                        remark.condition
                                                            ? (CONDITION_LABELS[
                                                                  remark
                                                                      .condition
                                                              ] ??
                                                              remark.condition)
                                                            : null,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ') || '—'}
                                                </div>
                                            </td>
                                            <td className="py-3 pr-3">
                                                <div className="font-medium">
                                                    {remark.referenceNo ?? '—'}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {remark.incidentDate ?? '—'}
                                                </div>
                                                {remark.location && (
                                                    <div className="text-xs text-muted-foreground">
                                                        {remark.location}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="py-3 pr-3">
                                                {remark.team ?? '—'}
                                            </td>
                                            <td className="py-3 pr-3">
                                                {remark.tag ? (
                                                    <span
                                                        className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium ${
                                                            TAG_STYLES[
                                                                remark.tag
                                                            ] ??
                                                            'bg-muted text-muted-foreground'
                                                        }`}
                                                    >
                                                        {TAG_LABELS[
                                                            remark.tag
                                                        ] ?? remark.tag}
                                                    </span>
                                                ) : (
                                                    '—'
                                                )}
                                            </td>
                                            <td className="py-3 pr-3 text-xs whitespace-nowrap">
                                                <div>
                                                    {remark.refusedEvaluation
                                                        ? 'Refused evaluation'
                                                        : 'Evaluated'}
                                                </div>
                                                <div>
                                                    {remark.refusedTreatment
                                                        ? 'Refused treatment'
                                                        : 'Treated'}
                                                </div>
                                                <div>
                                                    {remark.refusedTransport
                                                        ? 'Refused transport'
                                                        : 'Transported'}
                                                </div>
                                            </td>
                                            <td className="max-w-md py-3 leading-relaxed">
                                                {remark.remarks}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>

                        <div className="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-3 text-sm">
                            <span className="text-muted-foreground">
                                {remarks.total === 0
                                    ? 'No remarks on file'
                                    : `Showing ${remarks.from ?? 0}–${remarks.to ?? 0} of ${remarks.total}`}
                            </span>

                            <div className="flex items-center gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!remarks.prev_page_url}
                                    onClick={() =>
                                        goToPage(remarks.prev_page_url)
                                    }
                                >
                                    Previous
                                </Button>
                                <span className="text-muted-foreground">
                                    Page {remarks.current_page} of{' '}
                                    {remarks.last_page}
                                </span>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!remarks.next_page_url}
                                    onClick={() =>
                                        goToPage(remarks.next_page_url)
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

Remarks.layout = (
    props: Props & { currentTeam?: { slug: string } | null },
) => ({
    breadcrumbs: [
        {
            title: 'TABUK RESQ',
            href: props.currentTeam ? dashboard(props.currentTeam.slug) : '/',
        },
        {
            title: 'Remarks',
            href: props.currentTeam
                ? `/${props.currentTeam.slug}/remarks`
                : '/',
        },
    ],
});
