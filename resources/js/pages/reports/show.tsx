import { Head, router, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatDateTime } from '@/lib/datetime';
import { print, pdf, excel } from '@/routes/reports';

type ReportData = any;

type Props = {
    report: ReportData;
};

export default function ReportShow({ report }: Props) {
    const { currentTeam } = usePage<{ currentTeam: { slug: string } | null }>().props;
    const r = report.report;

    return (
        <>
            <Head title={r.title} />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            {r.title}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {r.period} · {r.generated_by ?? '—'} ·{' '}
                            {formatDateTime(r.generated_at)}
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <Button
                            variant="outline"
                            onClick={() =>
                                window.open(
                                    print.url({ current_team: currentTeam?.slug, report: r.id }),
                                    '_blank',
                                )
                            }
                        >
                            Print
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() =>
                                window.open(
                                    pdf.url({ current_team: currentTeam?.slug, report: r.id }),
                                    '_blank',
                                )
                            }
                        >
                            Download PDF
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() =>
                                window.open(
                                    excel.url({ current_team: currentTeam?.slug, report: r.id }),
                                    '_blank',
                                )
                            }
                        >
                            Download Excel
                        </Button>
                    </div>
                </header>

                <Card className="gap-3 py-4">
                    <CardHeader>
                        <CardTitle className="text-base">Summary</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-2 sm:grid-cols-4 text-sm">
                        <div>Total incidents: {report.summary.total_incidents}</div>
                        <div>Total patients: {report.summary.total_patients}</div>
                        <div>Resolved: {report.summary.resolved}</div>
                        <div>Cancelled: {report.summary.cancelled}</div>
                        <div>SOS count: {report.summary.sos_count}</div>
                        <div>Avg response time: {report.summary.avg_response_time ?? '—'}</div>
                        <div>Avg time to hospital: {report.summary.avg_time_to_hospital ?? '—'}</div>
                    </CardContent>
                </Card>

                <Card className="gap-3 py-4">
                    <CardHeader>
                        <CardTitle className="text-base">By accident type</CardTitle>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="text-left text-xs text-muted-foreground">
                                    <th className="py-2 pr-3">Type</th>
                                    <th className="py-2 pr-3">Count</th>
                                    <th className="py-2 pr-3">%</th>
                                    <th className="py-2 pr-3">Patients</th>
                                    <th className="py-2 pr-3">Minor</th>
                                    <th className="py-2 pr-3">Serious</th>
                                    <th className="py-2 pr-3">Life threatening</th>
                                </tr>
                            </thead>
                            <tbody>
                                {report.by_accident_type.map((row: any) => (
                                    <tr key={row.type} className="border-t border-border">
                                        <td className="py-2 pr-3">{row.label}</td>
                                        <td className="py-2 pr-3">{row.count}</td>
                                        <td className="py-2 pr-3">{row.percentage}%</td>
                                        <td className="py-2 pr-3">{row.patients}</td>
                                        <td className="py-2 pr-3">{row.minor}</td>
                                        <td className="py-2 pr-3">{row.serious}</td>
                                        <td className="py-2 pr-3">{row.life_threatening}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

ReportShow.layout = (props: { currentTeam?: { slug: string } | null }) => ({
    breadcrumbs: [
        {
            title: 'Reports',
            href: props.currentTeam ? `/${props.currentTeam.slug}/reports` : '/',
        },
        {
            title: 'Report',
            href: props.currentTeam ? `/${props.currentTeam.slug}/reports` : '/',
        },
    ],
});