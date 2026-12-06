import { Head, Link, router, usePage } from '@inertiajs/react';
import { Archive, Megaphone } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDateTime } from '@/lib/datetime';
import { dashboard } from '@/routes';

type AdvisoryRow = {
    id: number;
    title: string;
    message: string;
    severity: string;
    barangay: string | null;
    publishedAt: string | null;
    expiresAt: string | null;
    isActive: boolean;
    createdBy: string | null;
};

type BarangayOption = {
    id: number;
    name: string;
};

type Props = {
    advisories: AdvisoryRow[];
    barangays: BarangayOption[];
    severities: string[];
    stats: {
        active: number;
        critical: number;
        archived: number;
    };
};

type AdvisoryForm = {
    title: string;
    message: string;
    severity: string;
    barangay_id: string;
    expires_at: string;
};

const EMPTY_FORM: AdvisoryForm = {
    title: '',
    message: '',
    severity: 'info',
    barangay_id: '',
    expires_at: '',
};

function severityClasses(severity: string): string {
    switch (severity) {
        case 'critical':
            return 'bg-red-100 text-red-800 dark:bg-red-500/20 dark:text-red-200';
        case 'warning':
            return 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-200';
        default:
            return 'bg-blue-100 text-blue-800 dark:bg-blue-500/20 dark:text-blue-200';
    }
}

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

export default function Advisories({
    advisories,
    barangays,
    severities,
    stats,
}: Props) {
    const { currentTeam, errors } = usePage<{
        currentTeam: { slug: string } | null;
        errors: Record<string, string>;
    }>().props;
    const [form, setForm] = useState<AdvisoryForm>(EMPTY_FORM);

    const advisoriesPath = currentTeam
        ? `/${currentTeam.slug}/advisories`
        : '/';
    const archivedPath = currentTeam
        ? `/${currentTeam.slug}/advisories/archived`
        : '/';

    const setField = (field: keyof AdvisoryForm, value: string) => {
        setForm((current) => ({ ...current, [field]: value }));
    };

    const publish = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        router.post(
            advisoriesPath,
            {
                title: form.title,
                message: form.message,
                severity: form.severity,
                barangay_id:
                    form.barangay_id === '' ? null : Number(form.barangay_id),
                expires_at: form.expires_at === '' ? null : form.expires_at,
            },
            {
                preserveScroll: true,
                onSuccess: () => setForm(EMPTY_FORM),
            },
        );
    };

    const archive = (row: AdvisoryRow) => {
        router.patch(
            `${advisoriesPath}/${row.id}/archive`,
            {},
            { preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Advisories" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Advisories
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Publish public safety advisories to the mobile app.
                            Critical advisories are pushed at high priority.
                        </p>
                    </div>
                    <Button variant="outline" asChild>
                        <Link href={archivedPath}>
                            <Archive className="mr-2 size-4" />
                            Archived
                        </Link>
                    </Button>
                </header>

                <section
                    className="grid gap-4 sm:grid-cols-3"
                    aria-label="Advisory figures"
                >
                    <SummaryCard
                        label="Active"
                        value={stats.active}
                        accent="border-t-green-700"
                    />
                    <SummaryCard
                        label="Critical"
                        value={stats.critical}
                        accent="border-t-red-700"
                    />
                    <SummaryCard
                        label="Archived"
                        value={stats.archived}
                        accent="border-t-slate-600"
                    />
                </section>

                <Card className="gap-4 py-4" id="publish">
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <Megaphone className="size-4" />
                            Publish advisory
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form
                            className="grid gap-4 md:grid-cols-2"
                            onSubmit={publish}
                        >
                            <div className="grid gap-2 md:col-span-2">
                                <Label htmlFor="title">Title</Label>
                                <Input
                                    id="title"
                                    value={form.title}
                                    onChange={(event) =>
                                        setField('title', event.target.value)
                                    }
                                    placeholder="Road closure in Bulanao"
                                    required
                                />
                                {errors.title && (
                                    <p className="text-xs text-destructive">
                                        {errors.title}
                                    </p>
                                )}
                            </div>

                            <div className="grid gap-2 md:col-span-2">
                                <Label htmlFor="message">Message</Label>
                                <textarea
                                    id="message"
                                    value={form.message}
                                    onChange={(event) =>
                                        setField('message', event.target.value)
                                    }
                                    placeholder="Explain what happened and what residents should do."
                                    className="min-h-24 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                    required
                                />
                                {errors.message && (
                                    <p className="text-xs text-destructive">
                                        {errors.message}
                                    </p>
                                )}
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="severity">Severity</Label>
                                <select
                                    id="severity"
                                    value={form.severity}
                                    onChange={(event) =>
                                        setField(
                                            'severity',
                                            event.target.value,
                                        )
                                    }
                                    className="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                                >
                                    {severities.map((severity) => (
                                        <option key={severity} value={severity}>
                                            {severity
                                                .charAt(0)
                                                .toUpperCase() +
                                                severity.slice(1)}
                                        </option>
                                    ))}
                                </select>
                                {errors.severity && (
                                    <p className="text-xs text-destructive">
                                        {errors.severity}
                                    </p>
                                )}
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="barangay_id">
                                    Area (optional)
                                </Label>
                                <select
                                    id="barangay_id"
                                    value={form.barangay_id}
                                    onChange={(event) =>
                                        setField(
                                            'barangay_id',
                                            event.target.value,
                                        )
                                    }
                                    className="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                                >
                                    <option value="">All areas</option>
                                    {barangays.map((barangay) => (
                                        <option
                                            key={barangay.id}
                                            value={barangay.id}
                                        >
                                            {barangay.name}
                                        </option>
                                    ))}
                                </select>
                                {errors.barangay_id && (
                                    <p className="text-xs text-destructive">
                                        {errors.barangay_id}
                                    </p>
                                )}
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="expires_at">
                                    Expires (optional)
                                </Label>
                                <Input
                                    id="expires_at"
                                    type="datetime-local"
                                    value={form.expires_at}
                                    onChange={(event) =>
                                        setField(
                                            'expires_at',
                                            event.target.value,
                                        )
                                    }
                                />
                                {errors.expires_at && (
                                    <p className="text-xs text-destructive">
                                        {errors.expires_at}
                                    </p>
                                )}
                            </div>

                            <div className="flex items-end md:col-span-2">
                                <Button type="submit">Publish advisory</Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                <Card className="gap-3 py-4">
                    <CardHeader>
                        <CardTitle className="text-base">
                            Active advisories
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-3">
                        {advisories.length === 0 ? (
                            <p className="py-6 text-center text-sm text-muted-foreground">
                                No active advisories. Publish one above to show
                                it in the app.
                            </p>
                        ) : (
                            advisories.map((row) => (
                                <div
                                    key={row.id}
                                    className="rounded-lg border p-4"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Badge
                                                    className={severityClasses(
                                                        row.severity,
                                                    )}
                                                >
                                                    {row.severity}
                                                </Badge>
                                                {row.barangay && (
                                                    <span className="text-xs text-muted-foreground">
                                                        {row.barangay}
                                                    </span>
                                                )}
                                            </div>
                                            <h3 className="mt-1 font-semibold">
                                                {row.title}
                                            </h3>
                                        </div>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() => archive(row)}
                                        >
                                            Archive
                                        </Button>
                                    </div>
                                    <p className="mt-2 whitespace-pre-line text-sm text-muted-foreground">
                                        {row.message}
                                    </p>
                                    <div className="mt-3 flex flex-wrap gap-3 text-xs text-muted-foreground">
                                        <span>
                                            Published{' '}
                                            {formatDateTime(row.publishedAt)}
                                        </span>
                                        {row.expiresAt && (
                                            <span>
                                                Expires{' '}
                                                {formatDateTime(row.expiresAt)}
                                            </span>
                                        )}
                                        {row.createdBy && (
                                            <span>By {row.createdBy}</span>
                                        )}
                                    </div>
                                </div>
                            ))
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

Advisories.layout = (
    props: Props & { currentTeam?: { slug: string } | null },
) => ({
    breadcrumbs: [
        {
            title: 'TABUK RESQ',
            href: props.currentTeam ? dashboard(props.currentTeam.slug) : '/',
        },
        {
            title: 'Advisories',
            href: props.currentTeam
                ? `/${props.currentTeam.slug}/advisories`
                : '/',
        },
    ],
});
