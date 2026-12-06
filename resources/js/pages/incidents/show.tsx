import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { formatDateTime } from '@/lib/datetime';
import { dashboard } from '@/routes';
import { print as pcrPrint, pdf as pcrPdf } from '@/routes/incidents/pcr';
import { print as reportPrint, pdf as reportPdf } from '@/routes/incidents/report';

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

const SEVERITY_LABELS: Record<string, string> = {
    minor: 'Minor',
    serious: 'Serious',
    life_threatening: 'Life threatening',
};

type TimelineEntry = {
    status: string;
    note: string | null;
    changedAt: string | null;
    by: string | null;
};

type VitalSign = {
    recordedTime: string | null;
    bp: string | null;
    pulse: number | null;
    respiration: number | null;
    temp: number | null;
    spo2: number | null;
    gcs: number | null;
    o2Given: string | null;
    medication: string | null;
};

type PcrPatient = {
    name: string | null;
    civilStatus: string | null;
    age: number | null;
    gender: string | null;
    address: string | null;
    religion: string | null;
    conditionStatus: string | null;
    signsSymptoms: string | null;
    allergies: string | null;
    medication: string | null;
    pastHistory: string | null;
    lastIntake: string | null;
    events: string | null;
    remarks: string | null;
    injuryDescription: string | null;
    refusedEvaluation: boolean;
    refusedTreatment: boolean;
    refusedTransport: boolean;
    refusalName: string | null;
    refusalReason: string | null;
    refusalDatetime: string | null;
    patientCellphone: string | null;
    witnessName: string | null;
    witnessCellphone: string | null;
    injuries: string[];
    interventions: string[];
    vitalSigns: VitalSign[];
};

type PcrCrew = {
    name: string | null;
    role: string | null;
};

type PcrDetail = {
    status: string | null;
    statusNote: string | null;
    dateOfIncident: string | null;
    timeOfCall: string | null;
    callerName: string | null;
    concern: string | null;
    sceneLocation: string | null;
    vehicle: string | null;
    ambulance: string | null;
    team: string | null;
    timeEnRouteScene: string | null;
    timeArrivedScene: string | null;
    timeEnRouteHospital: string | null;
    timeArrivedHospital: string | null;
    timeEnRouteBase: string | null;
    timeArrivedBase: string | null;
    tag: string | null;
    emergencyType: string | null;
    endorsedHospital: string | null;
    endorsedBy: string | null;
    endorsedDate: string | null;
    endorsedTime: string | null;
    receivedBy: string | null;
    preparedBy: string | null;
    notedByTeamLeader: string | null;
    submittedBy: string | null;
    submittedAt: string | null;
    patients: PcrPatient[];
    crew: PcrCrew[];
};

type DocPhoto = {
    id: number;
    url: string;
    caption: string | null;
    takenAt: string | null;
    uploadedBy: string | null;
    createdAt: string | null;
};

type IncidentDetail = {
    id: number;
    referenceNo: string;
    accidentType: string;
    severity: string | null;
    status: string;
    isSos: boolean;
    reportsCount: number;
    casualtiesCount: number | null;
    pcrPatientsCount: number | null;
    description: string | null;
    voiceTranscript: string | null;
    location: string | null;
    barangay: string | null;
    callerName: string | null;
    callerPhone: string | null;
    reportedAt: string | null;
    responder: string | null;
    responderPhone: string | null;
    hospital: string | null;
    photoUrl: string | null;
    voiceUrl: string | null;
    suggestedEquipment: string[];
    timeline: TimelineEntry[];
    pcr: PcrDetail | null;
    documentationPhotos: DocPhoto[];
};

type Props = {
    incident: IncidentDetail;
};

function Detail({ label, value }: { label: string; value: string | number | null }) {
    return (
        <div>
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="text-sm font-medium">{value ?? '—'}</dd>
        </div>
    );
}

function hasValue(value: unknown): boolean {
    if (value === null || value === undefined) return false;
    if (typeof value === 'string') return value.trim() !== '';
    if (Array.isArray(value)) return value.length > 0;
    return true;
}

export default function IncidentShow({ incident }: Props) {
    const { currentTeam } = usePage<{
        currentTeam: { slug: string } | null;
    }>().props;

    const incidentsUrl = currentTeam ? `/${currentTeam.slug}/incidents` : '/';

    const pcr = incident.pcr;
    const [lightbox, setLightbox] = useState<string | null>(null);
    const [casualtiesDraft, setCasualtiesDraft] = useState<string>(
        incident.casualtiesCount === null
            ? ''
            : String(incident.casualtiesCount),
    );

    const saveCasualties = () => {
        if (casualtiesDraft === '' || !currentTeam) return;

        router.patch(
            `/${currentTeam.slug}/incidents/${incident.id}/casualties`,
            { casualties_count: Number(casualtiesDraft) },
            { preserveScroll: true },
        );
    };

    return (
        <>
            <Head title={incident.referenceNo} />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <header className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="text-2xl font-semibold tracking-tight">
                                {incident.referenceNo}
                            </h1>
                            <Badge variant="outline">
                                {STATUS_LABELS[incident.status] ??
                                    incident.status}
                            </Badge>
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
                        <p className="text-sm text-muted-foreground">
                            {ACCIDENT_LABELS[incident.accidentType] ??
                                incident.accidentType}
                            {' · '}
                            {incident.severity
                                ? (SEVERITY_LABELS[incident.severity] ??
                                  incident.severity)
                                : 'Severity not set'}
                            {' · '}
                            {formatDateTime(
                                incident.reportedAt,
                                'Time not recorded',
                            )}
                        </p>
                    </div>
                    <Button variant="outline" asChild>
                        <Link href={incidentsUrl}>All incidents</Link>
                    </Button>
                    {pcr && (
                        <>
                            <Button
                                variant="outline"
                                onClick={() =>
                                    window.open(
                                        pcrPrint.url({
                                            current_team: currentTeam?.slug,
                                            incident: incident.id,
                                        }),
                                        '_blank',
                                    )
                                }
                            >
                                Print PCR
                            </Button>
                            <Button
                                variant="outline"
                                onClick={() =>
                                    window.open(
                                        pcrPdf.url({
                                            current_team: currentTeam?.slug,
                                            incident: incident.id,
                                        }),
                                        '_blank',
                                    )
                                }
                            >
                                Download PCR PDF
                            </Button>
                        </>
                    )}
                    <Button
                        variant="outline"
                        onClick={() =>
                            window.open(
                                reportPrint.url({
                                    current_team: currentTeam?.slug,
                                    incident: incident.id,
                                }),
                                '_blank',
                            )
                        }
                    >
                        Print incident report
                    </Button>
                    <Button
                        variant="outline"
                        onClick={() =>
                            window.open(
                                reportPdf.url({
                                    current_team: currentTeam?.slug,
                                    incident: incident.id,
                                }),
                                '_blank',
                            )
                        }
                    >
                        Download incident PDF
                    </Button>
                </header>

                <div className="grid gap-4 xl:grid-cols-[1.4fr_1fr]">
                    <Card className="gap-3 py-4">
                        <CardHeader>
                            <CardTitle className="text-base">
                                Report details
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-4">
                            <dl className="grid gap-3 sm:grid-cols-2">
                                <Detail
                                    label="Reporter"
                                    value={incident.callerName}
                                />
                                <Detail
                                    label="Reporter phone"
                                    value={incident.callerPhone}
                                />
                                <Detail
                                    label="Location"
                                    value={incident.location}
                                />
                                <Detail
                                    label="Barangay"
                                    value={incident.barangay}
                                />
                                <Detail
                                    label="Accepted responder"
                                    value={incident.responder}
                                />
                                <Detail
                                    label="Responder phone"
                                    value={incident.responderPhone}
                                />
                                <Detail
                                    label="Hospital"
                                    value={incident.hospital}
                                />
                                <div>
                                    <dt className="text-xs text-muted-foreground">
                                        Casualties
                                    </dt>
                                    <dd className="flex flex-wrap items-center gap-2">
                                        <span className="text-sm font-medium">
                                            {incident.casualtiesCount ??
                                                'Unknown'}
                                        </span>
                                        <Input
                                            type="number"
                                            min={0}
                                            max={99}
                                            value={casualtiesDraft}
                                            onChange={(event) =>
                                                setCasualtiesDraft(
                                                    event.target.value,
                                                )
                                            }
                                            aria-label="Casualties"
                                            className="h-8 w-20"
                                        />
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={saveCasualties}
                                        >
                                            Save
                                        </Button>
                                    </dd>
                                </div>
                            </dl>

                            <div>
                                <div className="text-xs text-muted-foreground">
                                    Description
                                </div>
                                <p className="text-sm">
                                    {incident.description ??
                                        'No description was given.'}
                                </p>
                            </div>

                            {incident.voiceTranscript && (
                                <div>
                                    <div className="text-xs text-muted-foreground">
                                        Voice transcript
                                    </div>
                                    <p className="text-sm">
                                        {incident.voiceTranscript}
                                    </p>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="gap-3 py-4">
                        <CardHeader>
                            <CardTitle className="text-base">
                                Suggested equipment
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <ul className="flex flex-wrap gap-2 text-sm">
                                {incident.suggestedEquipment.map((item) => (
                                    <li
                                        key={item}
                                        className="rounded-full bg-muted px-2.5 py-1 text-xs font-medium capitalize"
                                    >
                                        {item}
                                    </li>
                                ))}
                            </ul>
                        </CardContent>
                    </Card>
                </div>

                <Card className="gap-3 py-4">
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            Patient Care Report
                            {pcr && (
                                <Badge variant="outline">
                                    {pcr.patients.length}{' '}
                                    {pcr.patients.length === 1
                                        ? 'patient'
                                        : 'patients'}
                                </Badge>
                            )}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-4">
                        {!pcr ? (
                            <p className="text-sm text-muted-foreground">
                                No PCR filed yet. Waiting for responder.
                            </p>
                        ) : (
                            <>
                                {pcr.status && (
                                    <div className="flex items-center gap-2">
                                        <Badge variant="outline">
                                            {pcr.status}
                                        </Badge>
                                        {pcr.statusNote && (
                                            <span className="text-xs text-muted-foreground">
                                                {pcr.statusNote}
                                            </span>
                                        )}
                                    </div>
                                )}

                                <div>
                                    <h3 className="mb-2 text-sm font-medium">
                                        Dispatch information
                                    </h3>
                                    <dl className="grid gap-3 sm:grid-cols-2">
                                        {hasValue(pcr.dateOfIncident) && (
                                            <Detail label="Date of incident" value={pcr.dateOfIncident} />
                                        )}
                                        {hasValue(pcr.timeOfCall) && (
                                            <Detail label="Time of call" value={pcr.timeOfCall} />
                                        )}
                                        {hasValue(pcr.callerName) && (
                                            <Detail label="Caller" value={pcr.callerName} />
                                        )}
                                        {hasValue(pcr.concern) && (
                                            <Detail label="Concern" value={pcr.concern} />
                                        )}
                                        {hasValue(pcr.sceneLocation) && (
                                            <Detail label="Scene location" value={pcr.sceneLocation} />
                                        )}
                                        {hasValue(pcr.vehicle) && (
                                            <Detail label="Vehicle" value={pcr.vehicle} />
                                        )}
                                        {hasValue(pcr.ambulance) && (
                                            <Detail label="Ambulance" value={pcr.ambulance} />
                                        )}
                                        {hasValue(pcr.team) && (
                                            <Detail label="Team" value={pcr.team} />
                                        )}
                                        {hasValue(pcr.timeEnRouteScene) && (
                                            <Detail label="Time en route scene" value={pcr.timeEnRouteScene} />
                                        )}
                                        {hasValue(pcr.timeArrivedScene) && (
                                            <Detail label="Time arrived scene" value={pcr.timeArrivedScene} />
                                        )}
                                        {hasValue(pcr.timeEnRouteHospital) && (
                                            <Detail label="Time en route hospital" value={pcr.timeEnRouteHospital} />
                                        )}
                                        {hasValue(pcr.timeArrivedHospital) && (
                                            <Detail label="Time arrived hospital" value={pcr.timeArrivedHospital} />
                                        )}
                                        {hasValue(pcr.timeEnRouteBase) && (
                                            <Detail label="Time en route base" value={pcr.timeEnRouteBase} />
                                        )}
                                        {hasValue(pcr.timeArrivedBase) && (
                                            <Detail label="Time arrived base" value={pcr.timeArrivedBase} />
                                        )}
                                        {hasValue(pcr.tag) && (
                                            <Detail label="Tag" value={pcr.tag} />
                                        )}
                                        {hasValue(pcr.emergencyType) && (
                                            <Detail label="Emergency type" value={pcr.emergencyType} />
                                        )}
                                    </dl>
                                </div>

                                {pcr.patients.map((patient, idx) => (
                                    <div key={idx} className="flex flex-col gap-3">
                                        <h3 className="text-sm font-medium">
                                            Patient details
                                            {pcr.patients.length > 1
                                                ? ` ${idx + 1}`
                                                : ''}
                                        </h3>
                                        <dl className="grid gap-3 sm:grid-cols-2">
                                            {hasValue(patient.name) && (
                                                <Detail label="Name" value={patient.name} />
                                            )}
                                            {hasValue(patient.age) && (
                                                <Detail label="Age" value={patient.age} />
                                            )}
                                            {hasValue(patient.gender) && (
                                                <Detail label="Gender" value={patient.gender} />
                                            )}
                                            {hasValue(patient.civilStatus) && (
                                                <Detail label="Civil status" value={patient.civilStatus} />
                                            )}
                                            {hasValue(patient.religion) && (
                                                <Detail label="Religion" value={patient.religion} />
                                            )}
                                            {hasValue(patient.address) && (
                                                <Detail label="Address" value={patient.address} />
                                            )}
                                            {hasValue(patient.conditionStatus) && (
                                                <Detail label="Condition" value={patient.conditionStatus} />
                                            )}
                                            {hasValue(patient.patientCellphone) && (
                                                <Detail label="Patient cellphone" value={patient.patientCellphone} />
                                            )}
                                            {hasValue(patient.allergies) && (
                                                <Detail label="Allergies" value={patient.allergies} />
                                            )}
                                            {hasValue(patient.medication) && (
                                                <Detail label="Medication" value={patient.medication} />
                                            )}
                                            {hasValue(patient.pastHistory) && (
                                                <Detail label="Past history" value={patient.pastHistory} />
                                            )}
                                            {hasValue(patient.signsSymptoms) && (
                                                <Detail label="Signs & symptoms" value={patient.signsSymptoms} />
                                            )}
                                            {hasValue(patient.events) && (
                                                <Detail label="Events" value={patient.events} />
                                            )}
                                            {hasValue(patient.remarks) && (
                                                <Detail label="Remarks" value={patient.remarks} />
                                            )}
                                            {hasValue(patient.lastIntake) && (
                                                <Detail label="Last intake" value={patient.lastIntake} />
                                            )}
                                            {hasValue(patient.injuryDescription) && (
                                                <Detail label="Injury description" value={patient.injuryDescription} />
                                            )}
                                            {hasValue(patient.witnessName) && (
                                                <Detail label="Witness" value={patient.witnessName} />
                                            )}
                                            {hasValue(patient.witnessCellphone) && (
                                                <Detail label="Witness cellphone" value={patient.witnessCellphone} />
                                            )}
                                        </dl>

                                        {hasValue(patient.injuries) && (
                                            <div>
                                                <div className="text-xs text-muted-foreground">Injuries</div>
                                                <p className="text-sm">
                                                    {patient.injuries.join(', ')}
                                                </p>
                                            </div>
                                        )}

                                        {hasValue(patient.interventions) && (
                                            <div>
                                                <div className="text-xs text-muted-foreground">Interventions</div>
                                                <p className="text-sm">
                                                    {patient.interventions.join(', ')}
                                                </p>
                                            </div>
                                        )}

                                        {hasValue(patient.vitalSigns) && (
                                            <div>
                                                <h4 className="mb-1 text-xs font-medium text-muted-foreground">
                                                    Vital signs
                                                </h4>
                                                <div className="overflow-x-auto">
                                                    <table className="w-full text-xs">
                                                        <thead>
                                                            <tr className="border-b border-border text-left">
                                                                <th className="py-1 pr-2">Time</th>
                                                                <th className="py-1 pr-2">BP</th>
                                                                <th className="py-1 pr-2">PR</th>
                                                                <th className="py-1 pr-2">RR</th>
                                                                <th className="py-1 pr-2">Temp</th>
                                                                <th className="py-1 pr-2">SpO2</th>
                                                                <th className="py-1 pr-2">GCS</th>
                                                                <th className="py-1 pr-2">O2</th>
                                                                <th className="py-1 pr-2">Medication</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            {patient.vitalSigns.map((vs, vidx) => (
                                                                <tr key={vidx} className="border-b border-border/50">
                                                                    <td className="py-1 pr-2">{vs.recordedTime ?? '—'}</td>
                                                                    <td className="py-1 pr-2">{vs.bp ?? '—'}</td>
                                                                    <td className="py-1 pr-2">{vs.pulse ?? '—'}</td>
                                                                    <td className="py-1 pr-2">{vs.respiration ?? '—'}</td>
                                                                    <td className="py-1 pr-2">{vs.temp ?? '—'}</td>
                                                                    <td className="py-1 pr-2">{vs.spo2 ?? '—'}</td>
                                                                    <td className="py-1 pr-2">{vs.gcs ?? '—'}</td>
                                                                    <td className="py-1 pr-2">{vs.o2Given ?? '—'}</td>
                                                                    <td className="py-1 pr-2">{vs.medication ?? '—'}</td>
                                                                </tr>
                                                            ))}
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        )}

                                        {(patient.refusedEvaluation ||
                                            patient.refusedTreatment ||
                                            patient.refusedTransport) && (
                                            <div>
                                                <div className="text-xs text-muted-foreground">
                                                    Refusal
                                                </div>
                                                <p className="text-sm">
                                                    {patient.refusalName ?? ''}
                                                    {patient.refusalName && patient.refusalReason ? ' — ' : ''}
                                                    {patient.refusalReason ?? ''}
                                                </p>
                                                {patient.refusalDatetime && (
                                                    <p className="text-xs text-muted-foreground">
                                                        {formatDateTime(patient.refusalDatetime)}
                                                    </p>
                                                )}
                                            </div>
                                        )}
                                    </div>
                                ))}

                                <div>
                                    <h3 className="mb-2 text-sm font-medium">
                                        Endorsement to hospital
                                    </h3>
                                    <dl className="grid gap-3 sm:grid-cols-2">
                                        {hasValue(pcr.endorsedHospital) && (
                                            <Detail label="Hospital" value={pcr.endorsedHospital} />
                                        )}
                                        {hasValue(pcr.endorsedBy) && (
                                            <Detail label="Endorsed by" value={pcr.endorsedBy} />
                                        )}
                                        {hasValue(pcr.endorsedDate) && (
                                            <Detail label="Endorsed date" value={pcr.endorsedDate} />
                                        )}
                                        {hasValue(pcr.endorsedTime) && (
                                            <Detail label="Endorsed time" value={pcr.endorsedTime} />
                                        )}
                                        {hasValue(pcr.receivedBy) && (
                                            <Detail label="Received by" value={pcr.receivedBy} />
                                        )}
                                    </dl>
                                </div>

                                {hasValue(pcr.crew) && (
                                    <div>
                                        <h3 className="mb-2 text-sm font-medium">Crew</h3>
                                        <ul className="flex flex-col gap-1 text-sm">
                                            {pcr.crew.map((c, cidx) => (
                                                <li key={cidx}>
                                                    {c.name ?? '—'}
                                                    {c.role ? ` — ${c.role}` : ''}
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                )}

                                <div>
                                    <h3 className="mb-2 text-sm font-medium">
                                        Filing details
                                    </h3>
                                    <dl className="grid gap-3 sm:grid-cols-2">
                                        {hasValue(pcr.preparedBy) && (
                                            <Detail label="Prepared by" value={pcr.preparedBy} />
                                        )}
                                        {hasValue(pcr.notedByTeamLeader) && (
                                            <Detail label="Noted by (team leader)" value={pcr.notedByTeamLeader} />
                                        )}
                                        {hasValue(pcr.submittedBy) && (
                                            <Detail label="Filled by" value={pcr.submittedBy} />
                                        )}
                                        {hasValue(pcr.submittedAt) && (
                                            <Detail
                                                label="Filled at"
                                                value={formatDateTime(pcr.submittedAt)}
                                            />
                                        )}
                                    </dl>
                                </div>
                            </>
                        )}
                    </CardContent>
                </Card>

                <Card className="gap-3 py-4">
                    <CardHeader>
                        <CardTitle className="text-base">
                            Scene documentation
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {incident.documentationPhotos.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No documentation photos yet.
                            </p>
                        ) : (
                            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4">
                                {incident.documentationPhotos.map((photo) => (
                                    <button
                                        key={photo.id}
                                        type="button"
                                        className="group overflow-hidden rounded-md border border-border text-left"
                                        onClick={() => setLightbox(photo.url)}
                                    >
                                        <img
                                            src={photo.url}
                                            alt={photo.caption ?? 'Scene documentation photo'}
                                            className="aspect-square w-full object-cover"
                                        />
                                        <div className="p-2">
                                            {photo.caption && (
                                                <div className="truncate text-xs font-medium">
                                                    {photo.caption}
                                                </div>
                                            )}
                                            <div className="text-[10px] text-muted-foreground">
                                                {photo.uploadedBy ?? 'Responder'}
                                                {photo.createdAt
                                                    ? ` · ${formatDateTime(photo.createdAt)}`
                                                    : ''}
                                            </div>
                                        </div>
                                    </button>
                                ))}
                            </div>
                        )}
                    </CardContent>
                </Card>

                {lightbox && (
                    <div
                        className="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4"
                        onClick={() => setLightbox(null)}
                    >
                        <img
                            src={lightbox}
                            alt="Scene documentation photo"
                            className="max-h-full max-w-full rounded-md object-contain"
                        />
                    </div>
                )}

                <div className="grid gap-4 xl:grid-cols-2">
                    <Card className="gap-3 py-4">
                        <CardHeader>
                            <CardTitle className="text-base">
                                Photo from the scene
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {incident.photoUrl ? (
                                <img
                                    src={incident.photoUrl}
                                    alt={`Scene photo for ${incident.referenceNo}`}
                                    className="max-h-80 w-full rounded-md border border-border object-contain"
                                />
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    No photo was attached to this report.
                                </p>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="gap-3 py-4">
                        <CardHeader>
                            <CardTitle className="text-base">
                                Voice report
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {incident.voiceUrl ? (
                                <audio
                                    controls
                                    preload="none"
                                    src={incident.voiceUrl}
                                    className="w-full"
                                >
                                    Your browser does not support the audio
                                    player.
                                </audio>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    No voice recording was attached to this
                                    report.
                                </p>
                            )}

                            <h3 className="mt-4 mb-2 text-sm font-medium">
                                Status timeline
                            </h3>
                            {incident.timeline.length > 0 ? (
                                <ol className="flex flex-col gap-3 text-sm">
                                    {incident.timeline.map((entry, index) => (
                                        <li
                                            key={`${entry.status}-${index}`}
                                            className="flex gap-3"
                                        >
                                            <span
                                                aria-hidden="true"
                                                className="mt-1.5 size-2 shrink-0 rounded-full bg-primary"
                                            />
                                            <div>
                                                <div className="font-medium">
                                                    {STATUS_LABELS[
                                                        entry.status
                                                    ] ?? entry.status}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {formatDateTime(
                                                        entry.changedAt,
                                                    )}
                                                    {entry.by
                                                        ? ` · ${entry.by}`
                                                        : ''}
                                                </div>
                                                {entry.note && (
                                                    <div className="text-xs">
                                                        {entry.note}
                                                    </div>
                                                )}
                                            </div>
                                        </li>
                                    ))}
                                </ol>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    No status changes recorded yet.
                                </p>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}

IncidentShow.layout = (props: {
    currentTeam?: { slug: string } | null;
    incident?: { referenceNo: string };
}) => ({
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
            title: props.incident?.referenceNo ?? 'Report',
            href: props.currentTeam
                ? `/${props.currentTeam.slug}/incidents`
                : '/',
        },
    ],
});
