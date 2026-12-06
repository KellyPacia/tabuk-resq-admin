import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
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
import { formatDateTime } from '@/lib/datetime';
import { dashboard } from '@/routes';
import TemporaryPasswordDialog, {
    type TemporaryPassword,
} from '@/components/temporary-password-dialog';

type ApplicationRow = {
    id: number;
    name: string;
    email: string;
    emailVerified: boolean;
    phone: string | null;
    responderIdNumber: string | null;
    responderAgency: string | null;
    status: 'none' | 'pending' | 'approved' | 'rejected';
    appliedAt: string | null;
    reviewedBy: string | null;
    reviewedAt: string | null;
    rejectReason: string | null;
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
    applications: Paginator<ApplicationRow>;
    stats: {
        pending: number;
        approved: number;
        rejected: number;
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

function statusClasses(status: ApplicationRow['status']) {
    switch (status) {
        case 'approved':
            return 'bg-green-100 text-green-800 dark:bg-green-500/20 dark:text-green-200';
        case 'pending':
            return 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-200';
        case 'rejected':
            return 'bg-red-100 text-red-800 dark:bg-red-500/20 dark:text-red-200';
        default:
            return 'bg-muted text-muted-foreground';
    }
}

export default function ResponderApplications({ applications, stats }: Props) {
    const page = usePage<{
        currentTeam: { slug: string } | null;
    }>();
    const currentTeam = page.props.currentTeam;
    const flash = page.flash as
        | { temporaryPassword?: TemporaryPassword }
        | undefined;

    const [rejecting, setRejecting] = useState<number | null>(null);
    const [reason, setReason] = useState('');
    const [resetTarget, setResetTarget] = useState<ApplicationRow | null>(null);
    const [temporaryPassword, setTemporaryPassword] =
        useState<TemporaryPassword | null>(null);

    useEffect(() => {
        if (flash?.temporaryPassword) {
            setTemporaryPassword(flash.temporaryPassword);
        }
    }, [flash]);

    const applicationsPath = currentTeam
        ? `/${currentTeam.slug}/responder-applications`
        : '/';

    const usersBase = currentTeam ? `/${currentTeam.slug}` : '';

    const approve = (row: ApplicationRow) => {
        router.patch(
            `${applicationsPath}/${row.id}/approve`,
            {},
            { preserveScroll: true },
        );
    };

    const reject = (row: ApplicationRow) => {
        router.patch(
            `${applicationsPath}/${row.id}/reject`,
            { reason },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setRejecting(null);
                    setReason('');
                },
            },
        );
    };

    const revoke = (row: ApplicationRow) => {
        router.patch(
            `${applicationsPath}/${row.id}/revoke`,
            {},
            { preserveScroll: true },
        );
    };

    const resetPassword = (row: ApplicationRow) => {
        router.post(
            `${usersBase}/users/${row.id}/reset-password`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => setResetTarget(null),
            },
        );
    };

    const goToPage = (url: string | null) => {
        if (!url) {
            return;
        }

        router.get(url, {}, { preserveScroll: true, preserveState: true });
    };

    return (
        <>
            <Head title="Responder Applications" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Responder Applications
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Approve or reject people who applied to join the
                            responder team from the mobile app.
                        </p>
                    </div>
                    <Badge variant="outline">{stats.pending} pending</Badge>
                </header>

                <section
                    className="grid gap-4 sm:grid-cols-3"
                    aria-label="Application figures"
                >
                    <SummaryCard
                        label="Pending"
                        value={stats.pending}
                        accent="border-t-amber-500"
                    />
                    <SummaryCard
                        label="Approved"
                        value={stats.approved}
                        accent="border-t-green-700"
                    />
                    <SummaryCard
                        label="Rejected"
                        value={stats.rejected}
                        accent="border-t-red-700"
                    />
                </section>

                <Card className="gap-3 py-4">
                    <CardHeader>
                        <CardTitle className="text-base">
                            Applications
                        </CardTitle>
                    </CardHeader>

                    <CardContent className="overflow-x-auto">
                        <table className="w-full min-w-[980px] text-sm">
                            <thead>
                                <tr className="text-left text-xs text-muted-foreground">
                                    <th className="py-2 pr-3 font-medium">
                                        Applicant
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Contact
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        ID number
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Agency
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Applied
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Status
                                    </th>
                                    <th className="py-2 font-medium">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {applications.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No responder applications yet
                                        </td>
                                    </tr>
                                ) : (
                                    applications.data.map((row) => (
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
                                                <Badge
                                                    variant={
                                                        row.emailVerified
                                                            ? 'default'
                                                            : 'secondary'
                                                    }
                                                    className="mt-1"
                                                >
                                                    {row.emailVerified
                                                        ? 'Email verified'
                                                        : 'Email unverified'}
                                                </Badge>
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {row.phone ?? '—'}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {row.responderIdNumber ?? '—'}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {row.responderAgency ?? '—'}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {row.appliedAt
                                                    ? formatDateTime(
                                                          row.appliedAt,
                                                      )
                                                    : '—'}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                <span
                                                    className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium capitalize ${statusClasses(row.status)}`}
                                                >
                                                    {row.status}
                                                </span>
                                                {row.rejectReason && (
                                                    <div className="mt-1 max-w-[220px] text-xs text-muted-foreground">
                                                        {row.rejectReason}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="py-3 align-top">
                                                <div className="flex flex-col gap-2">
                                                    {row.status === 'pending' && (
                                                        <div className="flex flex-col gap-2">
                                                            <div className="flex flex-wrap gap-2">
                                                                <Button
                                                                    size="sm"
                                                                    onClick={() =>
                                                                        approve(
                                                                            row,
                                                                        )
                                                                    }
                                                                >
                                                                    Approve
                                                                </Button>
                                                                <Button
                                                                    size="sm"
                                                                    variant="outline"
                                                                    onClick={() => {
                                                                        setRejecting(
                                                                            rejecting ===
                                                                                row.id
                                                                                ? null
                                                                                : row.id,
                                                                        );
                                                                        setReason(
                                                                            '',
                                                                        );
                                                                    }}
                                                                >
                                                                    Reject
                                                                </Button>
                                                            </div>

                                                            {rejecting ===
                                                                row.id && (
                                                                <div className="flex items-center gap-2">
                                                                    <Input
                                                                        value={
                                                                            reason
                                                                        }
                                                                        onChange={(
                                                                            event,
                                                                        ) =>
                                                                            setReason(
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                            )
                                                                        }
                                                                        placeholder="Reason for rejection"
                                                                        aria-label="Reason for rejection"
                                                                        className="h-8 w-56"
                                                                    />
                                                                    <Button
                                                                        size="sm"
                                                                        variant="destructive"
                                                                        disabled={
                                                                            reason.trim() ===
                                                                            ''
                                                                        }
                                                                        onClick={() =>
                                                                            reject(
                                                                                row,
                                                                            )
                                                                        }
                                                                    >
                                                                        Confirm
                                                                    </Button>
                                                                </div>
                                                            )}
                                                        </div>
                                                    )}

                                                    {row.status === 'approved' && (
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                revoke(row)
                                                            }
                                                        >
                                                            Revoke
                                                        </Button>
                                                    )}

                                                    {row.status === 'rejected' && (
                                                        <span className="text-xs text-muted-foreground">
                                                            Closed
                                                        </span>
                                                    )}

                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            setResetTarget(row)
                                                        }
                                                    >
                                                        Reset password
                                                    </Button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>

                        <div className="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-3 text-sm">
                            <span className="text-muted-foreground">
                                {applications.total === 0
                                    ? 'No applications to show'
                                    : `Showing ${applications.from ?? 0}–${applications.to ?? 0} of ${applications.total}`}
                            </span>

                            <div className="flex items-center gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!applications.prev_page_url}
                                    onClick={() =>
                                        goToPage(applications.prev_page_url)
                                    }
                                >
                                    Previous
                                </Button>
                                <span className="text-muted-foreground">
                                    Page {applications.current_page} of{' '}
                                    {applications.last_page}
                                </span>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!applications.next_page_url}
                                    onClick={() =>
                                        goToPage(applications.next_page_url)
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

ResponderApplications.layout = (
    props: Props & { currentTeam?: { slug: string } | null },
) => ({
    breadcrumbs: [
        {
            title: 'TABUK RESQ',
            href: props.currentTeam ? dashboard(props.currentTeam.slug) : '/',
        },
        {
            title: 'Responder Applications',
            href: props.currentTeam
                ? `/${props.currentTeam.slug}/responder-applications`
                : '/',
        },
    ],
});
