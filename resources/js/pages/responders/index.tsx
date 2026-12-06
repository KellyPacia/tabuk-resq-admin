import { Head, router, usePage, usePoll } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import TemporaryPasswordDialog, {
    type TemporaryPassword,
} from '@/components/temporary-password-dialog';

type ResponderRow = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    role: string;
    barangay: string | null;
    isActive: boolean;
    dutyStatus: string;
    reportsFiled: number;
    verified: number;
    crewAssignments: number;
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
    role: string;
};

type Props = {
    responders: Paginator<ResponderRow>;
    filters: Filters;
    roles: string[];
    stats: {
        total: number;
        active: number;
        crewAssignments: number;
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

export default function Responders({
    responders,
    filters,
    roles,
    stats,
}: Props) {
    usePoll(10000, { preserveScroll: true, preserveState: true });
    const page = usePage<{
        currentTeam: { slug: string } | null;
    }>();
    const currentTeam = page.props.currentTeam;
    const flash = page.flash as
        | { temporaryPassword?: TemporaryPassword }
        | undefined;
    const [search, setSearch] = useState(filters.search);
    const [resetTarget, setResetTarget] = useState<ResponderRow | null>(null);
    const [temporaryPassword, setTemporaryPassword] =
        useState<TemporaryPassword | null>(null);

    useEffect(() => {
        if (flash?.temporaryPassword) {
            setTemporaryPassword(flash.temporaryPassword);
        }
    }, [flash]);

    const respondersPath = currentTeam
        ? `/${currentTeam.slug}/responders`
        : '/';

    const usersBase = currentTeam ? `/${currentTeam.slug}` : '';

    const applyFilters = (overrides: Partial<Filters>) => {
        const next = { ...filters, search, ...overrides };
        const params = Object.fromEntries(
            Object.entries(next).filter(([, value]) => value !== ''),
        );

        router.get(respondersPath, params, {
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
            respondersPath,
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

    const resetPassword = (row: ResponderRow) => {
        router.post(
            `${usersBase}/users/${row.id}/reset-password`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => setResetTarget(null),
            },
        );
    };

    const hasFilters = filters.search !== '' || filters.role !== '';

    return (
        <>
            <Head title="Responders" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Responders
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Staff accounts and the incidents they reported,
                            verified or crewed.
                        </p>
                    </div>
                    <Badge variant="outline">{stats.total} accounts</Badge>
                </header>

                <section
                    className="grid gap-4 sm:grid-cols-3"
                    aria-label="Responder figures"
                >
                    <SummaryCard
                        label="Staff accounts"
                        value={stats.total}
                        accent="border-t-[#14213D]"
                    />
                    <SummaryCard
                        label="Active"
                        value={stats.active}
                        accent="border-t-green-700"
                    />
                    <SummaryCard
                        label="Crew assignments"
                        value={stats.crewAssignments}
                        accent="border-t-blue-700"
                    />
                </section>

                <Card className="gap-3 py-4">
                    <CardHeader className="flex-col gap-3 md:flex-row md:items-end md:justify-between">
                        <CardTitle className="text-base">
                            Responder table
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
                                    placeholder="Name, email or mobile"
                                    aria-label="Search responders"
                                />
                            </div>

                            <select
                                value={filters.role}
                                onChange={(event) =>
                                    applyFilters({ role: event.target.value })
                                }
                                className="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                                aria-label="Filter by role"
                            >
                                <option value="">All roles</option>
                                {roles.map((role) => (
                                    <option key={role} value={role}>
                                        {role === 'admin'
                                            ? 'Admin'
                                            : 'Responder'}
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
                        <table className="w-full min-w-[1000px] text-sm">
                            <thead>
                                <tr className="text-left text-xs text-muted-foreground">
                                    <th className="py-2 pr-3 font-medium">
                                        Responder
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Role
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Contact
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Barangay
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Status
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Reports filed
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Verified
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Crew assignments
                                    </th>
                                    <th className="py-2 font-medium">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {responders.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={9}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No responders match these filters
                                        </td>
                                    </tr>
                                ) : (
                                    responders.data.map((responder) => (
                                        <tr
                                            key={responder.id}
                                            className="border-t border-border"
                                        >
                                            <td className="py-3 pr-3 align-top">
                                                <div className="font-medium">
                                                    {responder.name}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {responder.email}
                                                </div>
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                <span className="inline-flex rounded-full bg-muted px-2 py-0.5 text-xs font-medium capitalize">
                                                    {responder.role}
                                                </span>
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {responder.phone ?? '—'}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {responder.barangay ?? '—'}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                <div className="flex flex-wrap gap-1">
                                                    <span
                                                        className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium ${
                                                            responder.isActive
                                                                ? 'bg-green-100 text-green-800 dark:bg-green-500/20 dark:text-green-200'
                                                                : 'bg-muted text-muted-foreground'
                                                        }`}
                                                    >
                                                        {responder.isActive
                                                            ? 'Active'
                                                            : 'Inactive'}
                                                    </span>
                                                    <span
                                                        className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium ${
                                                            responder.dutyStatus === 'available'
                                                                ? 'bg-green-100 text-green-800 dark:bg-green-500/20 dark:text-green-200'
                                                                : responder.dutyStatus === 'on_mission'
                                                                  ? 'bg-orange-100 text-orange-900 dark:bg-orange-500/20 dark:text-orange-100'
                                                                  : 'bg-muted text-muted-foreground'
                                                        }`}
                                                    >
                                                        {responder.dutyStatus === 'available'
                                                            ? 'Available'
                                                            : responder.dutyStatus === 'on_mission'
                                                              ? 'On mission'
                                                              : 'Off duty'}
                                                    </span>
                                                </div>
                                            </td>
                                            <td className="py-3 pr-3 align-top tabular-nums">
                                                {responder.reportsFiled}
                                            </td>
                                            <td className="py-3 pr-3 align-top tabular-nums">
                                                {responder.verified}
                                            </td>
                                            <td className="py-3 pr-3 align-top tabular-nums">
                                                {responder.crewAssignments}
                                            </td>
                                            <td className="py-3 align-top">
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        setResetTarget(
                                                            responder,
                                                        )
                                                    }
                                                >
                                                    Reset password
                                                </Button>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>

                        <div className="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-3 text-sm">
                            <span className="text-muted-foreground">
                                {responders.total === 0
                                    ? 'No responders to show'
                                    : `Showing ${responders.from ?? 0}–${responders.to ?? 0} of ${responders.total}`}
                            </span>

                            <div className="flex items-center gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!responders.prev_page_url}
                                    onClick={() =>
                                        goToPage(responders.prev_page_url)
                                    }
                                >
                                    Previous
                                </Button>
                                <span className="text-muted-foreground">
                                    Page {responders.current_page} of{' '}
                                    {responders.last_page}
                                </span>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!responders.next_page_url}
                                    onClick={() =>
                                        goToPage(responders.next_page_url)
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
                open={resetTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setResetTarget(null);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Reset password</DialogTitle>
                        <DialogDescription>
                            Generate a temporary password for{' '}
                            {resetTarget?.name}. Their current sign-ins will be
                            revoked and they will be required to choose a new
                            password.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button variant="secondary">Cancel</Button>
                        </DialogClose>
                        <Button
                            variant="destructive"
                            onClick={() =>
                                resetTarget && resetPassword(resetTarget)
                            }
                        >
                            Reset password
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <TemporaryPasswordDialog
                value={temporaryPassword}
                onClose={() => setTemporaryPassword(null)}
            />
        </>
    );
}

Responders.layout = (
    props: Props & { currentTeam?: { slug: string } | null },
) => ({
    breadcrumbs: [
        {
            title: 'TABUK RESQ',
            href: props.currentTeam ? dashboard(props.currentTeam.slug) : '/',
        },
        {
            title: 'Responders',
            href: props.currentTeam
                ? `/${props.currentTeam.slug}/responders`
                : '/',
        },
    ],
});
