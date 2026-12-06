import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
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

type ApprovalRow = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    requestedAt: string | null;
    requestedIp: string | null;
    status: 'pending' | 'approved' | 'rejected';
    approvedBy: string | null;
    reviewedAt: string | null;
    rejectReason: string | null;
    isSelf: boolean;
};

type NotificationRow = {
    id: string;
    name: string | null;
    email: string | null;
    createdAt: string | null;
    read: boolean;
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
    requests: Paginator<ApprovalRow>;
    notifications: NotificationRow[];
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

function statusClasses(status: ApprovalRow['status']) {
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

export default function AdminApprovals({
    requests,
    notifications,
    stats,
}: Props) {
    const page = usePage<{
        currentTeam: { slug: string } | null;
    }>();
    const currentTeam = page.props.currentTeam;

    const approvalsPath = currentTeam
        ? `/${currentTeam.slug}/admin-approvals`
        : '/';

    const [confirming, setConfirming] = useState<ApprovalRow | null>(null);
    const [rejecting, setRejecting] = useState<ApprovalRow | null>(null);
    const [reason, setReason] = useState('');

    const approve = (row: ApprovalRow) => {
        router.patch(
            `${approvalsPath}/${row.id}/approve`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => setConfirming(null),
            },
        );
    };

    const reject = (row: ApprovalRow) => {
        router.patch(
            `${approvalsPath}/${row.id}/reject`,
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

    const goToPage = (url: string | null) => {
        if (!url) {
            return;
        }

        router.get(url, {}, { preserveScroll: true, preserveState: true });
    };

    return (
        <>
            <Head title="Admin Approvals" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Admin Approvals
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Approve or reject people who registered for an
                            administrator account. Nobody can sign in until an
                            existing administrator approves them.
                        </p>
                    </div>
                    <Badge variant="outline">{stats.pending} pending</Badge>
                </header>

                {notifications.length > 0 && (
                    <Card className="gap-2 border-l-4 border-l-amber-500 py-4">
                        <CardHeader>
                            <CardTitle className="text-base">
                                Recent notifications
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-1 text-sm">
                            {notifications.map((notification) => (
                                <div
                                    key={notification.id}
                                    className="flex flex-wrap items-center justify-between gap-2 text-muted-foreground"
                                >
                                    <span>
                                        {notification.name ?? 'An account'}{' '}
                                        ({notification.email ?? 'no email'})
                                        requested admin access.
                                    </span>
                                    <span className="text-xs">
                                        {notification.createdAt
                                            ? formatDateTime(
                                                  notification.createdAt,
                                              )
                                            : ''}
                                    </span>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                )}

                <section
                    className="grid gap-4 sm:grid-cols-3"
                    aria-label="Approval figures"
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
                        <CardTitle className="text-base">Requests</CardTitle>
                    </CardHeader>

                    <CardContent className="overflow-x-auto">
                        <table className="w-full min-w-[900px] text-sm">
                            <thead>
                                <tr className="text-left text-xs text-muted-foreground">
                                    <th className="py-2 pr-3 font-medium">
                                        Administrator
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Requested
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        IP address
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Status
                                    </th>
                                    <th className="py-2 font-medium">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {requests.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={5}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No admin requests yet
                                        </td>
                                    </tr>
                                ) : (
                                    requests.data.map((row) => (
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
                                                {row.phone && (
                                                    <div className="text-xs text-muted-foreground">
                                                        {row.phone}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {row.requestedAt
                                                    ? formatDateTime(
                                                          row.requestedAt,
                                                      )
                                                    : '—'}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {row.requestedIp ?? '—'}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                <span
                                                    className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium capitalize ${statusClasses(row.status)}`}
                                                >
                                                    {row.status}
                                                </span>
                                                {row.approvedBy && (
                                                    <div className="mt-1 text-xs text-muted-foreground">
                                                        by {row.approvedBy}
                                                    </div>
                                                )}
                                                {row.rejectReason && (
                                                    <div className="mt-1 max-w-[220px] text-xs text-muted-foreground">
                                                        {row.rejectReason}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="py-3 align-top">
                                                {row.status === 'pending' &&
                                                !row.isSelf ? (
                                                    <div className="flex flex-wrap gap-2">
                                                        <Button
                                                            size="sm"
                                                            onClick={() =>
                                                                setConfirming(row)
                                                            }
                                                        >
                                                            Approve
                                                        </Button>
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() => {
                                                                setReason('');
                                                                setRejecting(
                                                                    row,
                                                                );
                                                            }}
                                                        >
                                                            Reject
                                                        </Button>
                                                    </div>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">
                                                        {row.isSelf
                                                            ? 'Your account'
                                                            : 'Closed'}
                                                    </span>
                                                )}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>

                        <div className="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-3 text-sm">
                            <span className="text-muted-foreground">
                                {requests.total === 0
                                    ? 'No requests to show'
                                    : `Showing ${requests.from ?? 0}–${requests.to ?? 0} of ${requests.total}`}
                            </span>

                            <div className="flex items-center gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!requests.prev_page_url}
                                    onClick={() =>
                                        goToPage(requests.prev_page_url)
                                    }
                                >
                                    Previous
                                </Button>
                                <span className="text-muted-foreground">
                                    Page {requests.current_page} of{' '}
                                    {requests.last_page}
                                </span>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!requests.next_page_url}
                                    onClick={() =>
                                        goToPage(requests.next_page_url)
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
                open={confirming !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setConfirming(null);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Approve this administrator?</DialogTitle>
                        <DialogDescription>
                            {confirming?.name} ({confirming?.email}) will be able
                            to sign in to the dashboard immediately. Make sure
                            you know who this person is.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button variant="secondary">Cancel</Button>
                        </DialogClose>
                        <Button
                            onClick={() =>
                                confirming && approve(confirming)
                            }
                        >
                            Yes, approve
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog
                open={rejecting !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setRejecting(null);
                        setReason('');
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Reject this request?</DialogTitle>
                        <DialogDescription>
                            {rejecting?.name} ({rejecting?.email}) will not be
                            able to sign in. The request is kept for the audit
                            trail and the reason is emailed to them.
                        </DialogDescription>
                    </DialogHeader>
                    <Input
                        value={reason}
                        onChange={(event) => setReason(event.target.value)}
                        placeholder="Reason for rejection"
                        aria-label="Reason for rejection"
                    />
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button variant="secondary">Cancel</Button>
                        </DialogClose>
                        <Button
                            variant="destructive"
                            disabled={reason.trim() === ''}
                            onClick={() => rejecting && reject(rejecting)}
                        >
                            Confirm rejection
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

AdminApprovals.layout = (
    props: Props & { currentTeam?: { slug: string } | null },
) => ({
    breadcrumbs: [
        {
            title: 'TABUK RESQ',
            href: props.currentTeam ? dashboard(props.currentTeam.slug) : '/',
        },
        {
            title: 'Admin Approvals',
            href: props.currentTeam
                ? `/${props.currentTeam.slug}/admin-approvals`
                : '/',
        },
    ],
});
