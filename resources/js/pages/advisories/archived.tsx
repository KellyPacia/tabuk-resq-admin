import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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

type Props = {
    advisories: AdvisoryRow[];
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

export default function ArchivedAdvisories({ advisories }: Props) {
    const { currentTeam } = usePage<{
        currentTeam: { slug: string } | null;
    }>().props;

    const advisoriesPath = currentTeam
        ? `/${currentTeam.slug}/advisories`
        : '/';

    return (
        <>
            <Head title="Archived Advisories" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Archived Advisories
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Advisories that expired or were archived by an
                            administrator. They no longer appear in the app.
                        </p>
                    </div>
                    <Button variant="outline" asChild>
                        <Link href={advisoriesPath}>
                            <ArrowLeft className="mr-2 size-4" />
                            Active advisories
                        </Link>
                    </Button>
                </header>

                <Card className="gap-3 py-4">
                    <CardHeader>
                        <CardTitle className="text-base">Archive</CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-3">
                        {advisories.length === 0 ? (
                            <p className="py-6 text-center text-sm text-muted-foreground">
                                Nothing has been archived yet.
                            </p>
                        ) : (
                            advisories.map((row) => (
                                <div
                                    key={row.id}
                                    className="rounded-lg border p-4"
                                >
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
                                                Expired{' '}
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

ArchivedAdvisories.layout = (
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
        {
            title: 'Archived',
            href: props.currentTeam
                ? `/${props.currentTeam.slug}/advisories/archived`
                : '/',
        },
    ],
});
