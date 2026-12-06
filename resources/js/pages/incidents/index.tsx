import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { Search, Trash2 } from 'lucide-react';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useState, type FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { formatDateTime } from '@/lib/datetime';
import { dashboard } from '@/routes';
import { exportMethod } from '@/routes/incidents';

const ACCIDENT_LABELS: Record<string, string> = {
    motorcycle_collision: 'Motorcycle collision',
    vehicle_collision: 'Vehicle collision',
    pedestrian_hit: 'Pedestrian hit',
    hit_and_run: 'Hit and run',
    other: 'Other',
};

const STATUS_LABELS: Record<string, string> = {
    new: 'New',
    verified: 'Verified',
    dispatched: 'Dispatched',
    en_route: 'En route',
    on_scene: 'On scene',
    transported: 'Transported',
    resolved: 'Resolved',
    cancelled: 'Cancelled',
};

const STATUS_STYLES: Record<string, string> = {
    new: 'bg-blue-100 text-blue-800 dark:bg-blue-500/20 dark:text-blue-200',
    verified: 'bg-sky-100 text-sky-800 dark:bg-sky-500/20 dark:text-sky-200',
    dispatched:
        'bg-amber-100 text-amber-900 dark:bg-amber-500/20 dark:text-amber-100',
    en_route:
        'bg-amber-100 text-amber-900 dark:bg-amber-500/20 dark:text-amber-100',
    on_scene:
        'bg-orange-100 text-orange-900 dark:bg-orange-500/20 dark:text-orange-100',
    transported:
        'bg-indigo-100 text-indigo-900 dark:bg-indigo-500/20 dark:text-indigo-100',
    resolved:
        'bg-green-100 text-green-800 dark:bg-green-500/20 dark:text-green-200',
    cancelled: 'bg-muted text-muted-foreground',
};

const SEVERITY_LABELS: Record<string, string> = {
    minor: 'Minor',
    serious: 'Serious',
    life_threatening: 'Life threatening',
};

const SEVERITY_STYLES: Record<string, string> = {
    minor: 'bg-green-100 text-green-800 dark:bg-green-500/20 dark:text-green-200',
    serious:
        'bg-amber-100 text-amber-900 dark:bg-amber-500/20 dark:text-amber-100',
    life_threatening:
        'bg-red-100 text-red-800 dark:bg-red-500/20 dark:text-red-200',
};

type IncidentRow = {
    id: number;
    referenceNo: string;
    accidentType: string;
    severity: string | null;
    status: string;
    isSos: boolean;
    reportsCount: number;
    location: string | null;
    barangay: string | null;
    assignee: string | null;
    callerName: string | null;
    patients: number | null;
    casualties: number | null;
    reportedAt: string | null;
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
    status: string;
    severity: string;
};

type Props = {
    incidents: Paginator<IncidentRow>;
    filters: Filters;
    onDuty: string | null;
    onDutyStaff: { id: number; name: string }[];
    statuses: string[];
    severities: string[];
    stats: {
        total: number;
        active: number;
        resolved: number;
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

export default function IncidentReports({
    incidents,
    filters,
    onDuty,
    onDutyStaff,
    statuses,
    severities,
    stats,
}: Props) {
    const { currentTeam } = usePage<{
        currentTeam: { slug: string } | null;
    }>().props;
    const [search, setSearch] = useState(filters.search);
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [deleteTarget, setDeleteTarget] = useState<IncidentRow | null>(null);

    const incidentListPath = currentTeam
        ? `/${currentTeam.slug}/incidents`
        : '/';

    const applyFilters = (overrides: Partial<Filters>) => {
        const next = { ...filters, search, ...overrides };
        const params = Object.fromEntries(
            Object.entries(next).filter(([, value]) => value !== ''),
        );

        router.get(incidentListPath, params, {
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
            incidentListPath,
            {},
            { preserveScroll: true, preserveState: true, replace: true },
        );
    };

    const toggleSelected = (id: number, checked: boolean) => {
        setSelectedIds((current) =>
            checked
                ? [...current, id]
                : current.filter((value) => value !== id),
        );
    };

    const toggleAllSelected = (checked: boolean) => {
        setSelectedIds(
            checked ? incidents.data.map((incident) => incident.id) : [],
        );
    };

    const deleteSelected = () => {
        if (
            !window.confirm(
                `Delete ${selectedIds.length} selected report(s)?`,
            )
        ) {
            return;
        }

        router.delete(incidentListPath, {
            data: { ids: selectedIds },
            preserveScroll: true,
            onSuccess: () => setSelectedIds([]),
        });
    };

    const deleteIncident = (incident: IncidentRow) => {
        router.delete(`${incidentListPath}/${incident.id}`, {
            preserveScroll: true,
            onSuccess: () => setDeleteTarget(null),
        });
    };

    const goToPage = (url: string | null) => {
        if (!url) {
            return;
        }

        router.get(url, {}, { preserveScroll: true, preserveState: true });
    };

    const hasFilters =
        filters.search !== '' ||
        filters.status !== '' ||
        filters.severity !== '';

    return (
        <>
            <Head title="Incident Reports" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Incident Reports
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Every road accident report on file, newest first.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge variant="outline">
                            {onDuty ? `On duty: ${onDuty}` : 'No one on duty'}
                        </Badge>
                        <Badge variant="outline">{stats.total} on file</Badge>
                        <Button
                            variant="outline"
                            onClick={() => {
                                const params: Record<string, string> = {};
                                if (filters.search) params.search = filters.search;
                                if (filters.status) params.status = filters.status;
                                if (filters.severity) params.severity = filters.severity;
                                window.open(
                                    exportMethod.url(
                                        { current_team: currentTeam?.slug },
                                        { query: { ...params, format: 'csv' } },
                                    ),
                                    '_blank',
                                );
                            }}
                        >
                            Export CSV
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() => {
                                const params: Record<string, string> = {};
                                if (filters.search) params.search = filters.search;
                                if (filters.status) params.status = filters.status;
                                if (filters.severity) params.severity = filters.severity;
                                window.open(
                                    exportMethod.url(
                                        { current_team: currentTeam?.slug },
                                        { query: { ...params, format: 'xlsx' } },
                                    ),
                                    '_blank',
                                );
                            }}
                        >
                            Export Excel
                        </Button>
                        {selectedIds.length > 0 && (
                            <Button
                                variant="destructive"
                                onClick={deleteSelected}
                            >
                                <Trash2 className="size-4" />
                                Delete selected ({selectedIds.length})
                            </Button>
                        )}
                    </div>
                </header>

                <section
                    className="grid gap-4 sm:grid-cols-3"
                    aria-label="Incident figures"
                >
                    <SummaryCard
                        label="Total reports"
                        value={stats.total}
                        accent="border-t-[#14213D]"
                    />
                    <SummaryCard
                        label="Active operations"
                        value={stats.active}
                        accent="border-t-red-600"
                    />
                    <SummaryCard
                        label="Resolved"
                        value={stats.resolved}
                        accent="border-t-green-700"
                    />
                </section>

                <Card className="gap-3 py-4">
                    <CardHeader className="flex-col gap-3 md:flex-row md:items-end md:justify-between">
                        <CardTitle className="text-base">
                            Incident report table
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
                                    placeholder="Reference, caller, location"
                                    aria-label="Search incident reports"
                                />
                            </div>

                            <select
                                value={filters.status}
                                onChange={(event) =>
                                    applyFilters({ status: event.target.value })
                                }
                                className="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                                aria-label="Filter by status"
                            >
                                <option value="">All statuses</option>
                                {statuses.map((status) => (
                                    <option key={status} value={status}>
                                        {STATUS_LABELS[status] ?? status}
                                    </option>
                                ))}
                            </select>

                            <select
                                value={filters.severity}
                                onChange={(event) =>
                                    applyFilters({
                                        severity: event.target.value,
                                    })
                                }
                                className="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                                aria-label="Filter by severity"
                            >
                                <option value="">All severities</option>
                                {severities.map((severity) => (
                                    <option key={severity} value={severity}>
                                        {SEVERITY_LABELS[severity] ?? severity}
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
                        <table className="w-full min-w-[900px] text-sm">
                            <thead>
                                <tr className="text-left text-xs text-muted-foreground">
                                    <th className="py-2 pr-3 font-medium">
                                        <Checkbox
                                            checked={
                                                incidents.data.length > 0 &&
                                                selectedIds.length ===
                                                    incidents.data.length
                                            }
                                            onCheckedChange={(checked) =>
                                                toggleAllSelected(checked === true)
                                            }
                                            aria-label="Select all incidents"
                                        />
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Reference
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Accident type
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Caller
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Location
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Severity
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Status
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Casualties
                                    </th>
                                    <th className="py-2 font-medium">
                                        Dispatched to
                                    </th>
                                    <th className="py-2 font-medium">
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {incidents.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={10}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No incident reports match these
                                            filters
                                        </td>
                                    </tr>
                                ) : (
                                    incidents.data.map((incident) => (
                                        <tr
                                            key={incident.id}
                                            className="border-t border-border"
                                        >
                                            <td className="py-3 pr-3 align-top">
                                                <Checkbox
                                                    checked={selectedIds.includes(
                                                        incident.id,
                                                    )}
                                                    onCheckedChange={(checked) =>
                                                        toggleSelected(
                                                            incident.id,
                                                            checked === true,
                                                        )
                                                    }
                                                    aria-label={`Select ${incident.referenceNo}`}
                                                />
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                <div className="flex items-center gap-2 font-medium">
                                                    <Link
                                                        href={`${incidentListPath}/${incident.id}`}
                                                        className="underline-offset-4 hover:underline"
                                                    >
                                                        {incident.referenceNo}
                                                    </Link>
                                                    {incident.isSos && (
                                                        <span className="rounded bg-red-100 px-1.5 py-0.5 text-[10px] font-semibold tracking-wide text-red-700 uppercase dark:bg-red-500/20 dark:text-red-200">
                                                            SOS
                                                        </span>
                                                    )}
                                                    {incident.reportsCount > 1 && (
                                                        <span className="rounded bg-blue-100 px-1.5 py-0.5 text-[10px] font-semibold tracking-wide text-blue-700 dark:bg-blue-500/20 dark:text-blue-200">
                                                            {incident.reportsCount} reports
                                                        </span>
                                                    )}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {incident.reportedAt
                                                        ? formatDateTime(
                                                              incident.reportedAt,
                                                          )
                                                        : '—'}
                                                </div>
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {ACCIDENT_LABELS[
                                                    incident.accidentType
                                                ] ?? incident.accidentType}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {incident.callerName ?? '—'}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                <div>
                                                    {incident.location ?? '—'}
                                                </div>
                                                {incident.barangay &&
                                                    incident.location !==
                                                        incident.barangay && (
                                                        <div className="text-xs text-muted-foreground">
                                                            {incident.barangay}
                                                        </div>
                                                    )}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {incident.severity ? (
                                                    <span
                                                        className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium ${
                                                            SEVERITY_STYLES[
                                                                incident
                                                                    .severity
                                                            ] ??
                                                            'bg-muted text-muted-foreground'
                                                        }`}
                                                    >
                                                        {SEVERITY_LABELS[
                                                            incident.severity
                                                        ] ?? incident.severity}
                                                    </span>
                                                ) : (
                                                    '—'
                                                )}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                <span
                                                    className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium ${
                                                        STATUS_STYLES[
                                                            incident.status
                                                        ] ??
                                                        'bg-muted text-muted-foreground'
                                                    }`}
                                                >
                                                    {STATUS_LABELS[
                                                        incident.status
                                                    ] ?? incident.status}
                                                </span>
                                            </td>
                                            <td className="py-3 pr-3 align-top tabular-nums">
                                                {incident.casualties ?? '—'}
                                            </td>
                                            <td className="py-3 align-top">
                                                {incident.assignee ? (
                                                    <div className="font-medium">
                                                        {incident.assignee}
                                                    </div>
                                                ) : onDutyStaff.length === 0 ? (
                                                    <span className="text-muted-foreground">
                                                        No one on duty
                                                    </span>
                                                ) : (
                                                    <Form
                                                        action={`${incidentListPath}/${incident.id}/dispatch`}
                                                        method="patch"
                                                        options={{
                                                            preserveScroll: true,
                                                        }}
                                                        className="flex items-center gap-2"
                                                    >
                                                        {({ processing }) => (
                                                            <>
                                                                <select
                                                                    name="assigned_user_id"
                                                                    defaultValue={
                                                                        onDutyStaff[0]
                                                                            .id
                                                                    }
                                                                    className="h-8 rounded-md border border-input bg-transparent px-2 text-xs shadow-xs"
                                                                    aria-label={`Responder on duty for ${incident.referenceNo}`}
                                                                >
                                                                    {onDutyStaff.map(
                                                                        (
                                                                            staff,
                                                                        ) => (
                                                                            <option
                                                                                key={
                                                                                    staff.id
                                                                                }
                                                                                value={
                                                                                    staff.id
                                                                                }
                                                                            >
                                                                                {
                                                                                    staff.name
                                                                                }
                                                                            </option>
                                                                        ),
                                                                    )}
                                                                </select>
                                                                <Button
                                                                    type="submit"
                                                                    size="sm"
                                                                    variant="outline"
                                                                    disabled={
                                                                        processing
                                                                    }
                                                                >
                                                                    Dispatch
                                                                </Button>
                                                            </>
                                                        )}
                                                    </Form>
                                                )}
                                            </td>
                                            <td className="py-3 align-top">
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="destructive"
                                                    onClick={() =>
                                                        setDeleteTarget(incident)
                                                    }
                                                >
                                                    <Trash2 className="size-4" />
                                                    Delete
                                                </Button>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>

                        <div className="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-3 text-sm">
                            <span className="text-muted-foreground">
                                {incidents.total === 0
                                    ? 'No reports to show'
                                    : `Showing ${incidents.from ?? 0}–${incidents.to ?? 0} of ${incidents.total}`}
                            </span>

                            <div className="flex items-center gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!incidents.prev_page_url}
                                    onClick={() =>
                                        goToPage(incidents.prev_page_url)
                                    }
                                >
                                    Previous
                                </Button>
                                <span className="text-muted-foreground">
                                    Page {incidents.current_page} of{' '}
                                    {incidents.last_page}
                                </span>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!incidents.next_page_url}
                                    onClick={() =>
                                        goToPage(incidents.next_page_url)
                                    }
                                >
                                    Next
                                </Button>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <Dialog
                open={deleteTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeleteTarget(null);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Delete incident report?</DialogTitle>
                        <DialogDescription>
                            This will permanently delete report{' '}
                            {deleteTarget?.referenceNo} and everything
                            attached to it. This cannot be undone.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setDeleteTarget(null)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            onClick={() => {
                                if (deleteTarget) {
                                    deleteIncident(deleteTarget);
                                }
                            }}
                        >
                            Delete
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

IncidentReports.layout = (
    props: Props & { currentTeam?: { slug: string } | null },
) => ({
    breadcrumbs: [
        {
            title: 'TABUK RESQ',
            href: props.currentTeam ? dashboard(props.currentTeam.slug) : '/',
        },
        {
            title: 'Incident Reports',
            href: props.currentTeam
                ? `/${props.currentTeam.slug}/incidents`
                : '/',
        },
    ],
});
