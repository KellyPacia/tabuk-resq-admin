import { Form, Head, Link, usePage } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import InputError from '@/components/input-error';
import { formatDateTime } from '@/lib/datetime';
import { dashboard } from '@/routes';

const ACCIDENT_LABELS: Record<string, string> = {
    motorcycle_collision: 'Motorcycle collision',
    vehicle_collision: 'Vehicle collision',
    pedestrian_hit: 'Pedestrian hit',
    hit_and_run: 'Hit and run',
    other: 'Other',
};

const CATEGORY_LABELS: Record<string, string> = {
    road_accident: 'Road accident',
    medical: 'Medical emergency',
    other: 'Other',
};

const SOURCE_LABELS: Record<string, string> = {
    concerned_citizen: 'Concerned citizen',
    walk_in: 'Walk-in',
    emergency_response: 'Emergency response',
    other: 'Other',
};

const SEVERITY_LABELS: Record<string, string> = {
    minor: 'Minor',
    serious: 'Serious',
    life_threatening: 'Life threatening',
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

type RecentReport = {
    id: number;
    referenceNo: string;
    accidentType: string;
    severity: string | null;
    status: string;
    location: string | null;
    barangay: string | null;
    onDuty: string | null;
    reportedAt: string | null;
};

type Props = {
    barangays: { id: number; name: string }[];
    accidentTypes: string[];
    severities: string[];
    categories: string[];
    sources: string[];
    recent: RecentReport[];
};

const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs';

export default function NewIncidentReport({
    barangays,
    accidentTypes,
    severities,
    categories,
    sources,
    recent,
}: Props) {
    const { currentTeam } = usePage<{
        currentTeam: { slug: string } | null;
    }>().props;

    const storeUrl = currentTeam ? `/${currentTeam.slug}/incidents` : '/';
    const incidentsUrl = currentTeam ? `/${currentTeam.slug}/incidents` : '/';

    return (
        <>
            <Head title="New Report" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            New Report
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            File a road accident report. New reports are saved
                            as pending and reference number is assigned
                            automatically.
                        </p>
                    </div>
                    <Button variant="outline" asChild>
                        <Link href={incidentsUrl}>All incidents</Link>
                    </Button>
                </header>

                <Card className="gap-4 py-4">
                    <CardHeader>
                        <CardTitle className="text-base">
                            Report details
                        </CardTitle>
                    </CardHeader>

                    <CardContent>
                        <Form
                            action={storeUrl}
                            method="post"
                            options={{ preserveScroll: true }}
                            resetOnSuccess
                            className="grid gap-4 md:grid-cols-2"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="caller_name">
                                            Caller name
                                        </Label>
                                        <Input
                                            id="caller_name"
                                            name="caller_name"
                                            placeholder="Who reported the incident"
                                            required
                                        />
                                        <InputError
                                            message={errors.caller_name}
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="caller_phone">
                                            Caller phone
                                        </Label>
                                        <Input
                                            id="caller_phone"
                                            name="caller_phone"
                                            placeholder="09XXXXXXXXX"
                                        />
                                        <InputError
                                            message={errors.caller_phone}
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="source">
                                            Report source
                                        </Label>
                                        <select
                                            id="source"
                                            name="source"
                                            className={selectClass}
                                            defaultValue="concerned_citizen"
                                        >
                                            {sources.map((source) => (
                                                <option
                                                    key={source}
                                                    value={source}
                                                >
                                                    {SOURCE_LABELS[source] ??
                                                        source}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={errors.source} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="incident_category">
                                            Category
                                        </Label>
                                        <select
                                            id="incident_category"
                                            name="incident_category"
                                            className={selectClass}
                                            defaultValue="road_accident"
                                            required
                                        >
                                            {categories.map((category) => (
                                                <option
                                                    key={category}
                                                    value={category}
                                                >
                                                    {CATEGORY_LABELS[
                                                        category
                                                    ] ?? category}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError
                                            message={errors.incident_category}
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="accident_type">
                                            Accident type
                                        </Label>
                                        <select
                                            id="accident_type"
                                            name="accident_type"
                                            className={selectClass}
                                            defaultValue="motorcycle_collision"
                                            required
                                        >
                                            {accidentTypes.map((type) => (
                                                <option key={type} value={type}>
                                                    {ACCIDENT_LABELS[type] ??
                                                        type}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError
                                            message={errors.accident_type}
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="severity">
                                            Severity
                                        </Label>
                                        <select
                                            id="severity"
                                            name="severity"
                                            className={selectClass}
                                            defaultValue="serious"
                                            required
                                        >
                                            {severities.map((severity) => (
                                                <option
                                                    key={severity}
                                                    value={severity}
                                                >
                                                    {SEVERITY_LABELS[
                                                        severity
                                                    ] ?? severity}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={errors.severity} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="barangay_id">
                                            Barangay
                                        </Label>
                                        <select
                                            id="barangay_id"
                                            name="barangay_id"
                                            className={selectClass}
                                            defaultValue=""
                                        >
                                            <option value="">
                                                Not specified
                                            </option>
                                            {barangays.map((barangay) => (
                                                <option
                                                    key={barangay.id}
                                                    value={barangay.id}
                                                >
                                                    {barangay.name}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError
                                            message={errors.barangay_id}
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="patients_count">
                                            Patients involved
                                        </Label>
                                        <Input
                                            id="patients_count"
                                            name="patients_count"
                                            type="number"
                                            min={0}
                                            max={99}
                                            defaultValue={1}
                                        />
                                        <InputError
                                            message={errors.patients_count}
                                        />
                                    </div>

                                    <div className="grid gap-2 md:col-span-2">
                                        <Label htmlFor="scene_location">
                                            Scene location
                                        </Label>
                                        <Input
                                            id="scene_location"
                                            name="scene_location"
                                            placeholder="Road, landmark, barangay"
                                            required
                                        />
                                        <InputError
                                            message={errors.scene_location}
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="cause_of_incident">
                                            Cause / description
                                        </Label>
                                        <Input
                                            id="cause_of_incident"
                                            name="cause_of_incident"
                                            placeholder="Collision of two motorcycles"
                                        />
                                        <InputError
                                            message={errors.cause_of_incident}
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="concern">Concern</Label>
                                        <Input
                                            id="concern"
                                            name="concern"
                                            defaultValue="Road accident"
                                        />
                                        <InputError message={errors.concern} />
                                    </div>

                                    <label className="flex items-center gap-2 text-sm md:col-span-2">
                                        <input
                                            type="checkbox"
                                            name="is_sos"
                                            value="1"
                                            className="size-4 rounded border-input"
                                        />
                                        Mark as SOS
                                    </label>

                                    <div className="flex items-center gap-2 md:col-span-2">
                                        <Button disabled={processing}>
                                            File report
                                        </Button>
                                        <Button variant="ghost" asChild>
                                            <Link href={incidentsUrl}>
                                                Cancel
                                            </Link>
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>

                <Card className="gap-3 py-4">
                    <CardHeader className="flex-row items-center justify-between">
                        <CardTitle className="text-base">
                            Latest reports on file
                        </CardTitle>
                        <Badge variant="outline">Newest first</Badge>
                    </CardHeader>

                    <CardContent className="overflow-x-auto">
                        <table className="w-full min-w-[760px] text-sm">
                            <thead>
                                <tr className="text-left text-xs text-muted-foreground">
                                    <th className="py-2 pr-3 font-medium">
                                        Reference
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Accident type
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
                                    <th className="py-2 font-medium">
                                        On duty
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {recent.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={6}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No reports on file yet
                                        </td>
                                    </tr>
                                ) : (
                                    recent.map((report) => (
                                        <tr
                                            key={report.id}
                                            className="border-t border-border"
                                        >
                                            <td className="py-3 pr-3 align-top">
                                                <div className="font-medium">
                                                    {report.referenceNo}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {report.reportedAt
                                                        ? formatDateTime(
                                                              report.reportedAt,
                                                          )
                                                        : '—'}
                                                </div>
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {ACCIDENT_LABELS[
                                                    report.accidentType
                                                ] ?? report.accidentType}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                <div>
                                                    {report.location ?? '—'}
                                                </div>
                                                {report.barangay && (
                                                    <div className="text-xs text-muted-foreground">
                                                        {report.barangay}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {report.severity
                                                    ? (SEVERITY_LABELS[
                                                          report.severity
                                                      ] ?? report.severity)
                                                    : '—'}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {STATUS_LABELS[report.status] ??
                                                    report.status}
                                            </td>
                                            <td className="py-3 align-top">
                                                {report.onDuty ??
                                                    'No one on duty'}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

NewIncidentReport.layout = (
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
        {
            title: 'New Report',
            href: props.currentTeam
                ? `/${props.currentTeam.slug}/incidents/create`
                : '/',
        },
    ],
});
