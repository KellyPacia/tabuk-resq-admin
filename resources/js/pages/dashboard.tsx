import { Head, Link, usePage, usePoll } from '@inertiajs/react';
import { Plus, Volume2 } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import {
    InjuryPieChart,
    type InjurySlice,
} from '@/components/injury-pie-chart';
import PendingInvitationsModal from '@/components/pending-invitations-modal';
import {
    TabukMap,
    type MapFocus,
    type MapFollow,
    type MapHospital,
    type MapIncident,
    type MapResponder,
    type MapRoute,
    type MapTrail,
} from '@/components/tabuk-map';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { formatDateTime } from '@/lib/datetime';
import { isInsideTabuk, TABUK_CENTER } from '@/lib/tabuk-boundary';
import { dashboard, logout } from '@/routes';
import type { DashboardInvitation } from '@/types';

type DashboardStats = {
    activeSos: number;
    awaitingResponder: number;
    respondersDeployed: number;
    avgResponseMinutes: number | null;
    incidentsThisMonth: number;
};

type OnDutyStaff = {
    id: number;
    name: string;
    phone: string | null;
    dutyStatus?: string;
};

type IncidentRow = {
    id: number;
    referenceNo: string;
    accidentType: string;
    location: string | null;
    status: string;
    casualtiesCount: number | null;
    onDuty: string | null;
    reportedAt: string | null;
    isSos: boolean;
    latitude: number;
    longitude: number;
    responderName: string | null;
    responderPhone: string | null;
    responderLocationAt: string | null;
    reporterName: string | null;
    reporterPhone: string | null;
};

type HospitalRow = {
    id: number;
    name: string;
    address: string | null;
    phone: string | null;
    latitude: number | null;
    longitude: number | null;
};

type LiveIncident = {
    id: number;
    reference_no: string;
    accident_type: string;
    severity: string;
    status: string;
    latitude: number;
    longitude: number;
    scene_location: string | null;
    place: string | null;
    is_sos: boolean;
    reported_at: string | null;
    caller_name: string | null;
    caller_phone: string | null;
};

type AwaitingIncident = {
    id: number;
    reference_no: string;
    accident_type: string;
    severity: string | null;
    status: string;
    latitude: number;
    longitude: number;
    scene_location: string | null;
    place: string | null;
    is_sos: boolean;
    reported_at: string | null;
    seconds_waiting: number;
    no_responder: boolean;
};

type TimelineEntry = {
    status: string;
    from_status: string | null;
    note: string | null;
    changed_at: string;
    by: string | null;
};

type TrackedIncident = {
    id: number;
    reference_no: string;
    status: string;
    accident_type: string;
    scene_location: string | null;
    latitude: number;
    longitude: number;
    is_tracking: boolean;
    dispatched_at: string | null;
    resolved_at: string | null;
    responder: {
        id: number;
        name: string;
        phone: string | null;
        latitude: number | null;
        longitude: number | null;
        speed: number | null;
        heading: number | null;
        recorded_at: string | null;
    } | null;
    trail: { latitude: number; longitude: number; recorded_at: string }[];
    hospital: {
        id: number;
        name: string;
        address: string | null;
        phone: string | null;
        latitude: number | null;
        longitude: number | null;
    } | null;
    destination: { latitude: number; longitude: number; label: string };
    distance_km: number | null;
    eta_minutes: number | null;
    delivered_hospital: string | null;
    timeline: TimelineEntry[];
};

type TrackingFeed = {
    active: TrackedIncident[];
    recently_resolved: TrackedIncident[];
};

type Props = {
    pendingInvitations?: DashboardInvitation[];
    stats?: DashboardStats;
    incidents?: IncidentRow[];
    injuries?: InjurySlice[];
    hospitals?: HospitalRow[];
    onDutyStaff?: OnDutyStaff[];
};

const ACCIDENT_LABELS: Record<string, string> = {
    motorcycle_collision: 'Motorcycle collision',
    vehicle_collision: 'Vehicle collision',
    pedestrian_hit: 'Pedestrian hit',
    hit_and_run: 'Hit and run',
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

const clockFormatter = new Intl.DateTimeFormat('en-PH', {
    timeZone: 'Asia/Manila',
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
    second: '2-digit',
    hour12: true,
});

const timeFormatter = new Intl.DateTimeFormat('en-PH', {
    timeZone: 'Asia/Manila',
    hour: 'numeric',
    minute: '2-digit',
    hour12: true,
});

const LIVE_POLL_MS = 3000;
const ACTIVE_INCIDENT_STATUSES = new Set([
    'new',
    'verified',
    'dispatched',
    'en_route',
    'on_scene',
]);
const SOS_ACTIVE_STATUSES = new Set([
    'new',
    'verified',
    'dispatched',
    'en_route',
    'on_scene',
]);
const TRACKING_POLL_MS = 5000;
const NO_RESPONDER_AFTER_SECONDS = 90;

function haversineMeters(
    a: { latitude: number; longitude: number },
    b: { latitude: number; longitude: number },
): number {
    const toRad = (value: number) => (value * Math.PI) / 180;
    const earthRadius = 6371000;
    const dLat = toRad(b.latitude - a.latitude);
    const dLng = toRad(b.longitude - a.longitude);
    const lat1 = toRad(a.latitude);
    const lat2 = toRad(b.latitude);
    const h =
        Math.sin(dLat / 2) ** 2 +
        Math.cos(lat1) * Math.cos(lat2) * Math.sin(dLng / 2) ** 2;

    return 2 * earthRadius * Math.asin(Math.sqrt(h));
}
const ALARM_SOUND = '/alarm.wav';

/** A crew whose last position report is older than this is drawn grey. */
const STALE_AFTER_MS = 30_000;

function formatTime(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? '—' : timeFormatter.format(date);
}

function LiveClock() {
    const [now, setNow] = useState<string | null>(null);

    useEffect(() => {
        const tick = () => setNow(clockFormatter.format(new Date()));

        tick();
        const timer = setInterval(tick, 1000);

        return () => clearInterval(timer);
    }, []);

    return <span className="tabular-nums">{now ?? '—'}</span>;
}

function KpiCard({
    label,
    value,
    suffix = '',
    accent,
}: {
    label: string;
    value: number | string;
    suffix?: string;
    accent: string;
}) {
    return (
        <Card className={`gap-1 border-t-4 py-3 sm:py-4 ${accent}`}>
            <CardContent>
                <span className="text-xs text-muted-foreground sm:text-[13px]">
                    {label}
                </span>
                <div className="text-2xl font-semibold tabular-nums sm:text-3xl">
                    {value}
                    {suffix}
                </div>
            </CardContent>
        </Card>
    );
}

export default function Dashboard({
    pendingInvitations = [],
    stats: initialStats = {
        activeSos: 0,
        awaitingResponder: 0,
        respondersDeployed: 0,
        avgResponseMinutes: null,
        incidentsThisMonth: 0,
    },
    incidents = [],
    injuries = [],
    hospitals = [],
    onDutyStaff = [],
}: Props) {
    const { currentTeam, pendingAdminApprovals = 0 } = usePage<{
        currentTeam: { slug: string } | null;
        pendingAdminApprovals?: number;
    }>().props;

    usePoll(10000, { preserveScroll: true, preserveState: true });

    const [showInvitations, setShowInvitations] = useState(
        pendingInvitations.length > 0,
    );
    const [autoFocus, setAutoFocus] = useState(true);
    const [alertsEnabled, setAlertsEnabled] = useState(false);
    const [audioBlocked, setAudioBlocked] = useState(false);
    const [focus, setFocus] = useState<MapFocus | null>(null);
    const [liveIncidents, setLiveIncidents] = useState<MapIncident[]>([]);
    const [routeCache, setRouteCache] = useState<
        Record<
            number,
            {
                points: { latitude: number; longitude: number }[];
                distanceMeters: number | null;
                durationSeconds: number | null;
                routeOrigin: { latitude: number; longitude: number };
                lastOrigin: { latitude: number; longitude: number };
                destination: { latitude: number; longitude: number };
                attemptedAt: number;
                failed: boolean;
            }
        >
    >({});
    const routeCacheRef = useRef(routeCache);
    const routeInFlightRef = useRef<Set<number>>(new Set());
    const [recentIncidents, setRecentIncidents] = useState<IncidentRow[]>(
        incidents,
    );
    const [stats, setStats] = useState<DashboardStats>(initialStats);
    const [awaiting, setAwaiting] = useState<AwaitingIncident[]>([]);
    const [nowTick, setNowTick] = useState(() => Date.now());
    const [tracking, setTracking] = useState<TrackingFeed>({
        active: [],
        recently_resolved: [],
    });
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const [showAllHospitals, setShowAllHospitals] = useState(false);
    const [hospitalSearch, setHospitalSearch] = useState('');

    const latestIdRef = useRef<number | null>(null);
    const autoFocusRef = useRef(autoFocus);
    const alertsEnabledRef = useRef(alertsEnabled);
    const alarmRef = useRef<HTMLAudioElement | null>(null);

    useEffect(() => {
        alertsEnabledRef.current = alertsEnabled;
    }, [alertsEnabled]);

    useEffect(() => {
        routeCacheRef.current = routeCache;
    }, [routeCache]);

    const toggleAutoFocus = () => {
        setAutoFocus((current) => {
            autoFocusRef.current = !current;

            return !current;
        });
    };

    const unlockAudio = useCallback(async () => {
        const audio = alarmRef.current;
        let ok = true;

        if (audio) {
            audio.muted = true;
            try {
                await audio.play();
                audio.pause();
                audio.currentTime = 0;
                audio.muted = false;
            } catch {
                audio.muted = false;
                ok = false;
            }
        }

        if (ok) {
            setAlertsEnabled(true);
            setAudioBlocked(false);
            if (
                typeof Notification !== 'undefined' &&
                Notification.permission === 'default'
            ) {
                void Notification.requestPermission();
            }
        } else {
            setAlertsEnabled(false);
            setAudioBlocked(true);
        }

        return ok;
    }, []);

    useEffect(() => {
        let removed = false;
        const events = ['click', 'keydown', 'touchstart', 'mousemove'];

        const handler = async () => {
            if (removed) {
                return;
            }

            const ok = await unlockAudio();

            if (ok) {
                removed = true;
                events.forEach((event) =>
                    document.removeEventListener(event, handler),
                );
            }
        };

        events.forEach((event) =>
            document.addEventListener(event, handler, { passive: true }),
        );

        return () => {
            events.forEach((event) =>
                document.removeEventListener(event, handler),
            );
        };
    }, [unlockAudio]);

    useEffect(() => {
        const ticker = setInterval(() => setNowTick(Date.now()), 1000);

        return () => clearInterval(ticker);
    }, []);

    const activeAlarms = awaiting;

    const noResponderIds = useMemo(
        () =>
            new Set(
                awaiting
                    .filter(
                        (incident) =>
                            incident.no_responder ||
                            Math.max(
                                0,
                                Math.floor(
                                    (nowTick -
                                        new Date(
                                            incident.reported_at ??
                                                new Date().toISOString(),
                                        ).getTime()) /
                                        1000,
                                ),
                            ) >= NO_RESPONDER_AFTER_SECONDS,
                    )
                    .map((incident) => incident.id),
            ),
        [awaiting, nowTick],
    );

    const shouldRing = alertsEnabled && activeAlarms.length > 0;

    useEffect(() => {
        const audio = alarmRef.current;

        if (!audio) {
            return;
        }

        if (!shouldRing) {
            audio.pause();
            audio.currentTime = 0;

            return;
        }

        let cancelled = false;

        const attempt = () => {
            audio.loop = true;
            void audio
                .play()
                .then(() => {
                    if (!cancelled) {
                        setAudioBlocked(false);
                    }
                })
                .catch(() => {
                    if (!cancelled) {
                        setAudioBlocked(true);
                        setAlertsEnabled(false);
                    }
                });
        };

        attempt();
        const retry = setInterval(() => {
            if (!cancelled && audio.paused) {
                attempt();
            }
        }, 2000);

        return () => {
            cancelled = true;
            clearInterval(retry);
            audio.pause();
            audio.currentTime = 0;
        };
    }, [shouldRing]);

    useEffect(() => {
        if (activeAlarms.length === 0) {
            document.title = 'TABUK RESQ';

            return;
        }

        let show = false;
        const timer = setInterval(() => {
            show = !show;
            document.title = show ? '🚨 NEW INCIDENT' : 'TABUK RESQ';
        }, 1000);

        return () => {
            clearInterval(timer);
            document.title = 'TABUK RESQ';
        };
    }, [activeAlarms.length]);

    useEffect(() => {
        if (!currentTeam) {
            return;
        }

        let isCancelled = false;

        const poll = async () => {
            const query =
                latestIdRef.current === null
                    ? ''
                    : `?after_id=${latestIdRef.current}`;

            try {
                const response = await fetch(
                    `/${currentTeam.slug}/dashboard/live-incidents${query}`,
                    {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                    },
                );

                if (!response.ok || isCancelled) {
                    return;
                }

                const data = (await response.json()) as {
                    incidents: LiveIncident[];
                    awaiting?: AwaitingIncident[];
                    recent_incidents?: IncidentRow[];
                    latest_id: number;
                };

                if (isCancelled) {
                    return;
                }

                setAwaiting(data.awaiting ?? []);

                if (data.recent_incidents) {
                    setRecentIncidents(data.recent_incidents);

                    setStats((previous) => ({
                        ...previous,
                        activeSos: (data.recent_incidents ?? []).filter((incident) =>
                            ACTIVE_INCIDENT_STATUSES.has(incident.status),
                        ).length,
                        awaitingResponder: (data.awaiting ?? []).length,
                    }));
                }

                if (latestIdRef.current === null) {
                    latestIdRef.current = data.latest_id;

                    return;
                }

                latestIdRef.current = data.latest_id;

                if (data.incidents.length === 0) {
                    return;
                }

                const fresh: MapIncident[] = data.incidents.map((incident) => ({
                    id: incident.id,
                    referenceNo: incident.reference_no,
                    accidentType: incident.accident_type,
                    location: incident.place ?? incident.scene_location,
                    latitude: Number(incident.latitude),
                    longitude: Number(incident.longitude),
                    isSos: Boolean(incident.is_sos),
                    status: incident.status,
                    reporterName: incident.caller_name ?? null,
                    reporterPhone: incident.caller_phone ?? null,
                    reportedAt: incident.reported_at,
                    responderName: null,
                    responderPhone: null,
                    responderLocationAt: null,
                    detailUrl: `/${currentTeam?.slug ?? ''}/incidents/${incident.id}`,
                }));

                setLiveIncidents((current) => {
                    const merged = new Map<number, MapIncident>();

                    [...fresh, ...current].forEach((incident) =>
                        merged.set(incident.id, incident),
                    );

                    return [...merged.values()].slice(0, 12);
                });

                const newest = data.incidents[data.incidents.length - 1];
                const label =
                    ACCIDENT_LABELS[newest.accident_type] ??
                    newest.accident_type;
                const place =
                    newest.place ??
                    newest.scene_location ??
                    'an unknown location';

                toast(`New incident: ${label} at ${place}`);

                if (
                    typeof Notification !== 'undefined' &&
                    Notification.permission === 'granted'
                ) {
                    new Notification('New incident', {
                        body: `${label} at ${place}`,
                        tag: `incident-${newest.id}`,
                    });
                }

                if (
                    autoFocusRef.current &&
                    isInsideTabuk(
                        Number(newest.latitude),
                        Number(newest.longitude),
                    )
                ) {
                    setFocus({
                        latitude: Number(newest.latitude),
                        longitude: Number(newest.longitude),
                        zoom: 16,
                        incidentId: newest.id,
                        key: newest.id,
                    });
                }

            } catch (error) {
                console.error('Live incidents poll failed', error);
            }
        };

        void poll();
        const timer = setInterval(() => void poll(), LIVE_POLL_MS);

        return () => {
            isCancelled = true;
            clearInterval(timer);
        };
    }, [currentTeam?.slug]);

    useEffect(() => {
        if (!currentTeam) {
            return;
        }

        let isCancelled = false;

        const poll = async () => {
            try {
                const response = await fetch(
                    `/${currentTeam.slug}/dashboard/tracking`,
                    {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                    },
                );

                if (!response.ok || isCancelled) {
                    return;
                }

                const data = (await response.json()) as TrackingFeed;

                if (isCancelled) {
                    return;
                }

                const previousIds = previousActiveIdsRef.current;
                const nextIds = new Set(
                    data.active.map((incident) => incident.id),
                );
                const closedIds = previousIds
                    ? [...previousIds].filter((id) => !nextIds.has(id))
                    : [];

                for (const id of closedIds) {
                    const resolved = data.recently_resolved.find(
                        (incident) => incident.id === id,
                    );

                    if (resolved?.delivered_hospital) {
                        toast(
                            `Delivered to ${resolved.delivered_hospital}`,
                            { duration: 10000 },
                        );
                    }
                }

                if (
                    selectedIdRef.current !== null &&
                    closedIds.includes(selectedIdRef.current)
                ) {
                    setSelectedId(null);
                }

                if (
                    data.active.length === 0 &&
                    (previousIds?.size ?? 0) > 0
                ) {
                    setFocus({
                        latitude: TABUK_CENTER[0],
                        longitude: TABUK_CENTER[1],
                        zoom: 12,
                        key: Date.now(),
                    });
                }

                previousActiveIdsRef.current = nextIds;

                setTracking(data);
            } catch (error) {
                console.error('Responder tracking poll failed', error);
            }
        };

        void poll();
        const timer = setInterval(() => void poll(), TRACKING_POLL_MS);

        return () => {
            isCancelled = true;
            clearInterval(timer);
        };
    }, [currentTeam?.slug]);

    const previousFirstIdRef = useRef<number | null>(null);
    const previousActiveIdsRef = useRef<Set<number> | null>(null);
    const selectedIdRef = useRef<number | null>(null);

    useEffect(() => {
        selectedIdRef.current = selectedId;
    }, [selectedId]);

    useEffect(() => {
        const first = tracking.active[0];

        if (!first) {
            previousFirstIdRef.current = null;

            return;
        }

        const selectedStillActive = tracking.active.some(
            (incident) => incident.id === selectedId,
        );
        const newerAcceptedAppeared =
            previousFirstIdRef.current !== null &&
            previousFirstIdRef.current !== first.id;

        if (
            selectedId === null ||
            !selectedStillActive ||
            newerAcceptedAppeared
        ) {
            setSelectedId(first.id);
        }

        previousFirstIdRef.current = first.id;
    }, [tracking.active, selectedId]);

    useEffect(() => {
        if (!currentTeam) {
            return;
        }

        const now = Date.now();
        const activeIds = new Set(
            tracking.active.map((incident) => incident.id),
        );
        let cacheChanged = false;

        Object.keys(routeCacheRef.current).forEach((key) => {
            const id = Number(key);

            if (!activeIds.has(id)) {
                delete routeCacheRef.current[id];
                cacheChanged = true;
            }
        });

        tracking.active.forEach((incident) => {
            const responder = incident.responder;

            if (
                responder?.latitude == null ||
                responder?.longitude == null
            ) {
                return;
            }

            const destination =
                incident.status === 'transported' &&
                incident.hospital?.latitude != null &&
                incident.hospital?.longitude != null
                    ? {
                          latitude: incident.hospital.latitude,
                          longitude: incident.hospital.longitude,
                      }
                    : {
                          latitude: incident.latitude,
                          longitude: incident.longitude,
                      };
            const origin = {
                latitude: responder.latitude,
                longitude: responder.longitude,
            };
            const cached = routeCacheRef.current[incident.id];
            const destinationChanged =
                !cached ||
                cached.destination.latitude !== destination.latitude ||
                cached.destination.longitude !== destination.longitude;
            const moved = cached
                ? haversineMeters(cached.lastOrigin, origin) > 50
                : true;
            const stale =
                !cached || now - cached.attemptedAt > 25000;

            if (!cached || destinationChanged || moved || stale) {
                if (routeInFlightRef.current.has(incident.id)) {
                    return;
                }

                routeInFlightRef.current.add(incident.id);

                void (async () => {
                    const attemptedAt = Date.now();

                    try {
                        const url = `https://router.project-osrm.org/route/v1/driving/${origin.longitude},${origin.latitude};${destination.longitude},${destination.latitude}?overview=full&geometries=geojson`;
                        const response = await fetch(url);

                        if (!response.ok) {
                            throw new Error(
                                `OSRM request failed: ${response.status}`,
                            );
                        }

                        const data = (await response.json()) as {
                            routes?: Array<{
                                geometry?: {
                                    coordinates?: [number, number][];
                                };
                                distance?: number;
                                duration?: number;
                            }>;
                        };
                        const route = data.routes?.[0];

                        if (
                            !route?.geometry?.coordinates ||
                            route.geometry.coordinates.length < 2
                        ) {
                            throw new Error('OSRM returned no route');
                        }

                        const points = route.geometry.coordinates.map(
                            ([longitude, latitude]) => ({
                                latitude,
                                longitude,
                            }),
                        );

                        routeCacheRef.current[incident.id] = {
                            points,
                            distanceMeters: route.distance ?? null,
                            durationSeconds: route.duration ?? null,
                            routeOrigin: origin,
                            lastOrigin: origin,
                            destination,
                            attemptedAt,
                            failed: false,
                        };
                    } catch (error) {
                        console.error('OSRM route fetch failed', error);

                        const previous =
                            routeCacheRef.current[incident.id];

                        if (previous) {
                            routeCacheRef.current[incident.id] = {
                                ...previous,
                                lastOrigin: origin,
                                destination,
                                attemptedAt,
                                failed: true,
                            };
                        } else {
                            routeCacheRef.current[incident.id] = {
                                points: [],
                                distanceMeters: null,
                                durationSeconds: null,
                                routeOrigin: origin,
                                lastOrigin: origin,
                                destination,
                                attemptedAt,
                                failed: true,
                            };
                        }
                    } finally {
                        routeInFlightRef.current.delete(
                            incident.id,
                        );
                        setRouteCache({ ...routeCacheRef.current });
                    }
                })();
            }
        });

        if (cacheChanged) {
            setRouteCache({ ...routeCacheRef.current });
        }
    }, [tracking.active, currentTeam]);

    const mapIncidents = useMemo(() => {
        const merged = new Map<number, MapIncident>();
        const statusById = new Map(
            recentIncidents.map((incident) => [incident.id, incident.status]),
        );

        recentIncidents.forEach((incident) => {
            if (!ACTIVE_INCIDENT_STATUSES.has(incident.status)) {
                return;
            }

            merged.set(incident.id, {
                id: incident.id,
                referenceNo: incident.referenceNo,
                accidentType: incident.accidentType,
                location: incident.location,
                latitude: incident.latitude,
                longitude: incident.longitude,
                isSos: incident.isSos,
                status: incident.status,
                reporterName: incident.reporterName,
                reporterPhone: incident.reporterPhone,
                reportedAt: incident.reportedAt,
                responderName: incident.responderName,
                responderPhone: incident.responderPhone,
                responderLocationAt: incident.responderLocationAt,
                detailUrl: `/${currentTeam?.slug ?? ''}/incidents/${incident.id}`,
            });
        });

        liveIncidents.forEach((incident) => {
            const status =
                statusById.get(incident.id) ?? incident.status;

            if (!ACTIVE_INCIDENT_STATUSES.has(status)) {
                return;
            }

            merged.set(incident.id, {
                ...incident,
                status,
                detailUrl: incident.detailUrl || `/${currentTeam?.slug ?? ''}/incidents/${incident.id}`,
            });
        });

        return [...merged.values()].filter(
            (incident) =>
                isInsideTabuk(incident.latitude, incident.longitude),
        );
    }, [recentIncidents, liveIncidents, currentTeam]);

    const sosActiveIncidents = useMemo(
        () =>
            mapIncidents.filter((incident) =>
                SOS_ACTIVE_STATUSES.has(incident.status),
            ),
        [mapIncidents],
    );

    const mostRecentSosIncident = useMemo(() => {
        if (sosActiveIncidents.length === 0) {
            return null;
        }

        return [...sosActiveIncidents].sort((a, b) => {
            const ta = a.reportedAt
                ? new Date(a.reportedAt).getTime()
                : 0;
            const tb = b.reportedAt
                ? new Date(b.reportedAt).getTime()
                : 0;

            return tb - ta;
        })[0];
    }, [sosActiveIncidents]);

    const handleSosClick = useCallback(() => {
        if (!mostRecentSosIncident) {
            toast('No active SOS right now');

            return;
        }

        setFocus({
            latitude: mostRecentSosIncident.latitude,
            longitude: mostRecentSosIncident.longitude,
            zoom: 16,
            incidentId: mostRecentSosIncident.id,
            key: `sos-${mostRecentSosIncident.id}-${Date.now()}`,
        });
    }, [mostRecentSosIncident]);

    const selected =
        tracking.active.find((incident) => incident.id === selectedId) ??
        tracking.active[0] ??
        null;

    const delivered =
        !selected && selectedId !== null
            ? (tracking.recently_resolved.find(
                  (incident) => incident.id === selectedId,
              ) ?? null)
            : null;

    const mapResponders: MapResponder[] = useMemo(
        () =>
            tracking.active
                .filter(
                    (incident) =>
                        incident.responder?.latitude !== null &&
                        incident.responder?.latitude !== undefined &&
                        incident.responder?.longitude !== null &&
                        incident.responder?.longitude !== undefined,
                )
                .map((incident) => {
                    const recordedAt = incident.responder?.recorded_at;
                    const updatedAt = recordedAt
                        ? new Date(recordedAt).getTime()
                        : null;

                    return {
                        incidentId: incident.id,
                        name: incident.responder?.name ?? 'Responder',
                        phone: incident.responder?.phone ?? null,
                        latitude: incident.responder?.latitude as number,
                        longitude: incident.responder?.longitude as number,
                        statusLabel: `Status: ${
                            STATUS_LABELS[incident.status] ?? incident.status
                        }`,
                        lastUpdateLabel:
                            recordedAt !== undefined && recordedAt !== null
                                ? `Last update: ${formatTime(recordedAt)}`
                                : 'No position reported yet',
                        isStale:
                            updatedAt === null ||
                            Date.now() - updatedAt > STALE_AFTER_MS,
                    };
                }),
        [tracking.active],
    );

    const mapTrails: MapTrail[] = useMemo(
        () =>
            tracking.active
                .filter((incident) => incident.trail.length > 1)
                .map((incident) => ({
                    incidentId: incident.id,
                    points: incident.trail.map((point) => ({
                        latitude: point.latitude,
                        longitude: point.longitude,
                    })),
                })),
        [tracking.active],
    );

    const mapRoutes: MapRoute[] = useMemo(
        () =>
            tracking.active.flatMap((incident) => {
                const responder = incident.responder;
                const legs: MapRoute[] = [];

                if (
                    responder?.latitude == null ||
                    responder?.longitude == null
                ) {
                    return legs;
                }

                const responderPoint = {
                    latitude: responder.latitude,
                    longitude: responder.longitude,
                };
                const incidentPoint = {
                    latitude: incident.latitude,
                    longitude: incident.longitude,
                };

                const drivesToIncident =
                    incident.status === 'dispatched' ||
                    incident.status === 'en_route';
                const drivesToHospital =
                    incident.status === 'transported';

                if (drivesToIncident || drivesToHospital) {
                    const destination = drivesToHospital
                        ? incident.hospital
                        : null;
                    const destinationPoint =
                        destination?.latitude != null &&
                        destination?.longitude != null
                            ? {
                                  latitude: destination.latitude,
                                  longitude: destination.longitude,
                              }
                            : incidentPoint;
                    const cached = routeCache[incident.id];
                    const hasRoad =
                        !!cached &&
                        !cached.failed &&
                        cached.points.length > 1;

                    legs.push({
                        incidentId: incident.id,
                        points: hasRoad
                            ? cached!.points
                            : [responderPoint, destinationPoint],
                        dashed: !hasRoad,
                        distanceMeters: cached?.distanceMeters ?? null,
                        durationSeconds: cached?.durationSeconds ?? null,
                    });
                }

                const hospital = incident.hospital;

                if (
                    hospital?.latitude != null &&
                    hospital?.longitude != null &&
                    incident.status !== 'transported'
                ) {
                    legs.push({
                        incidentId: incident.id,
                        points: [incidentPoint, {
                            latitude: hospital.latitude,
                            longitude: hospital.longitude,
                        }],
                        dashed: true,
                    });
                }

                return legs;
            }),
        [tracking.active, routeCache],
    );

    const mapHospitals: MapHospital[] = useMemo(
        () =>
            tracking.active
                .filter(
                    (incident) =>
                        incident.destination.label === 'hospital' &&
                        incident.hospital?.latitude !== null &&
                        incident.hospital?.latitude !== undefined &&
                        incident.hospital?.longitude !== null &&
                        incident.hospital?.longitude !== undefined,
                )
                .map((incident) => ({
                    incidentId: incident.id,
                    name: incident.hospital?.name ?? 'Hospital',
                    address: incident.hospital?.address ?? null,
                    phone: incident.hospital?.phone ?? null,
                    latitude: incident.hospital?.latitude as number,
                    longitude: incident.hospital?.longitude as number,
                })),
        [tracking.active],
    );

    const referenceLocation = selected ?? delivered ?? null;
    const referenceLatitude =
        referenceLocation?.latitude ?? null;
    const referenceLongitude =
        referenceLocation?.longitude ?? null;

    const nearbyHospitals = useMemo(() => {
        const inside = hospitals.filter(
            (hospital) =>
                hospital.latitude !== null &&
                hospital.longitude !== null &&
                isInsideTabuk(
                    hospital.latitude as number,
                    hospital.longitude as number,
                ),
        );

        const withDistance = inside.map((hospital) => {
            let distance: number | null = null;

            if (
                referenceLatitude !== null &&
                referenceLongitude !== null &&
                hospital.latitude !== null &&
                hospital.longitude !== null
            ) {
                const toRadians = (value: number) =>
                    (value * Math.PI) / 180;
                const earthRadiusKm = 6371;
                const latitudeDelta = toRadians(
                    (hospital.latitude as number) - referenceLatitude,
                );
                const longitudeDelta = toRadians(
                    (hospital.longitude as number) - referenceLongitude,
                );
                const a =
                    Math.sin(latitudeDelta / 2) ** 2 +
                    Math.cos(toRadians(referenceLatitude)) *
                        Math.cos(toRadians(hospital.latitude as number)) *
                        Math.sin(longitudeDelta / 2) ** 2;
                distance =
                    earthRadiusKm *
                    2 *
                    Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
            }

            return { ...hospital, distance };
        });

        if (referenceLatitude === null || referenceLongitude === null) {
            return withDistance;
        }

        return withDistance.sort(
            (left, right) =>
                (left.distance ?? Number.POSITIVE_INFINITY) -
                (right.distance ?? Number.POSITIVE_INFINITY),
        );
    }, [hospitals, referenceLatitude, referenceLongitude]);

    const follow: MapFollow | null = (() => {
        if (!selected || !selected.responder) {
            return null;
        }

        const { latitude, longitude, recorded_at } = selected.responder;

        if (latitude === null || longitude === null) {
            return null;
        }

        return {
            latitude,
            longitude,
            key: `${selected.id}:${recorded_at ?? selected.status}`,
        };
    })();

    return (
        <>
            <Head title="TABUK RESQ" />
            <PendingInvitationsModal
                invitations={pendingInvitations}
                open={pendingInvitations.length > 0 && showInvitations}
                onOpenChange={setShowInvitations}
            />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                {!alertsEnabled && (
                    <div
                        role="alert"
                        className="rounded-lg border-2 border-red-700 bg-red-600 px-4 py-3 text-center text-lg font-bold text-white shadow-lg"
                    >
                        ALERTS ARE OFF — click anywhere to turn on sound
                    </div>
                )}
                {activeAlarms.length > 0 && (
                    <div
                        role="alert"
                        className="animate-pulse rounded-lg border-2 border-red-700 bg-red-600 px-4 py-3 text-center text-lg font-bold text-white shadow-lg"
                    >
                        🚨 NEW INCIDENT —{' '}
                        {ACCIDENT_LABELS[activeAlarms[0].accident_type] ??
                            activeAlarms[0].accident_type}{' '}
                        at{' '}
                        {activeAlarms[0].place ??
                            activeAlarms[0].scene_location ??
                            'Unknown location'}{' '}
                        ({activeAlarms[0].reference_no})
                    </div>
                )}
                <header className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            TABUK RESQ
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Emergency Incident Reporting, Dispatch, and
                            Monitoring System
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {alertsEnabled && (
                            <span className="inline-flex items-center gap-2 rounded-md bg-green-600 px-3 py-2 text-sm font-medium text-white">
                                <Volume2 className="size-4" />
                                Alerts ON
                            </span>
                        )}
                        <Button
                            type="button"
                            className="min-h-11 bg-red-700 text-white hover:bg-red-800 sm:min-h-0"
                            asChild
                        >
                            <Link
                                href={
                                    currentTeam
                                        ? `/${currentTeam.slug}/incidents/create`
                                        : '#'
                                }
                            >
                                <Plus />
                                Log Incident
                            </Link>
                        </Button>
                        <Button
                            variant="outline"
                            asChild
                            className="min-h-11 sm:min-h-0"
                        >
                            <Link href={logout()} as="button" method="post">
                                Log out
                            </Link>
                        </Button>
                    </div>
                </header>

                {pendingAdminApprovals > 0 && currentTeam && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        <span>
                            <strong>{pendingAdminApprovals}</strong>{' '}
                            {pendingAdminApprovals === 1
                                ? 'admin account request is'
                                : 'admin account requests are'}{' '}
                            waiting for approval.
                        </span>
                        <Button
                            asChild
                            size="sm"
                            variant="outline"
                            className="border-amber-400 bg-white text-amber-900 hover:bg-amber-100"
                        >
                            <Link
                                href={`/${currentTeam.slug}/admin-approvals`}
                            >
                                Review requests
                            </Link>
                        </Button>
                    </div>
                )}

                <audio
                    ref={alarmRef}
                    src={ALARM_SOUND}
                    loop
                    preload="auto"
                    className="hidden"
                    aria-hidden="true"
                />

                {awaiting.length > 0 && (
                    <section
                        aria-label="Unhandled incident alarms"
                        className="flex flex-col gap-2"
                    >
                        {awaiting.map((incident) => {
                            const label =
                                ACCIDENT_LABELS[incident.accident_type] ??
                                incident.accident_type;
                            const waiting = Math.max(
                                0,
                                Math.floor(
                                    (nowTick -
                                        new Date(
                                            incident.reported_at ??
                                                new Date().toISOString(),
                                        ).getTime()) /
                                        1000,
                                ),
                            );
                            const noResponder = noResponderIds.has(
                                incident.id,
                            );
                            const critical = waiting >= 300;

                            return (
                                <div
                                    key={incident.id}
                                    role="alert"
                                    className={
                                        critical
                                            ? 'flex flex-wrap items-center justify-between gap-3 rounded-lg border-2 border-red-900 bg-red-900 px-4 py-3 text-white shadow-lg'
                                            : 'flex flex-wrap items-center justify-between gap-3 rounded-lg border-2 border-red-700 bg-red-600 px-4 py-3 text-white shadow-lg'
                                    }
                                >
                                    <div className="flex items-start gap-3">
                                        <span
                                            aria-hidden="true"
                                            className="mt-1.5 size-3 animate-pulse rounded-full bg-white"
                                        />
                                        <div>
                                            <div className="text-base font-semibold">
                                                {noResponder
                                                    ? 'No responder yet'
                                                    : 'New incident'}{' '}
                                                · {label}
                                            </div>
                                            <div className="text-sm text-red-50">
                                                {SEVERITY_LABELS[
                                                    incident.severity ?? ''
                                                ] ?? 'Severity not set'}{' '}
                                                ·{' '}
                                                {incident.place ??
                                                    incident.scene_location ??
                                                    'Unknown location'}{' '}
                                                ·{' '}
                                                {formatTime(
                                                    incident.reported_at,
                                                )}
                                            </div>
                                            <div className="text-xs text-red-100">
                                                {incident.reference_no} · waiting{' '}
                                                {waiting}s
                                                {critical
                                                    ? ' · NO RESPONSE FOR 5 MIN: call responders'
                                                    : ''}
                                                {alertsEnabled
                                                    ? ''
                                                    : ' · sound off'}
                                            </div>
                                            {noResponder && onDutyStaff.length > 0 && (
                                                <div className="mt-2 flex flex-wrap gap-2 text-xs">
                                                    {onDutyStaff.map((staff) => (
                                                        <a
                                                            key={staff.id}
                                                            href={
                                                                staff.phone
                                                                    ? `tel:${staff.phone}`
                                                                    : '#'
                                                            }
                                                            className="inline-flex items-center gap-1 rounded bg-white/20 px-2 py-1 font-medium text-white hover:bg-white/30"
                                                        >
                                                            {staff.name}
                                                            {staff.phone
                                                                ? ` · ${staff.phone}`
                                                                : ''}
                                                        </a>
                                                    ))}
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="secondary"
                                            className="min-h-11 sm:min-h-0"
                                            onClick={() => {
                                                setFocus({
                                                    latitude: Number(
                                                        incident.latitude,
                                                    ),
                                                    longitude: Number(
                                                        incident.longitude,
                                                    ),
                                                    zoom: 16,
                                                    incidentId: incident.id,
                                                    key: Date.now(),
                                                });
                                            }}
                                        >
                                            Show on map
                                        </Button>
                                    </div>
                                </div>
                            );
                        })}
                    </section>
                )}

                <section
                    className="grid grid-cols-2 gap-3 sm:grid-cols-4 sm:gap-4"
                    aria-label="Key figures"
                >
                    <KpiCard
                        label="Active SOS alerts"
                        value={stats.activeSos}
                        accent="border-t-red-600"
                    />
                    <KpiCard
                        label="Awaiting responder"
                        value={stats.awaitingResponder}
                        accent="border-t-amber-600"
                    />
                    <KpiCard
                        label="Responders on duty"
                        value={stats.respondersDeployed}
                        accent="border-t-blue-700"
                    />
                    <KpiCard
                        label="Avg. response time"
                        value={stats.avgResponseMinutes ?? '—'}
                        suffix={stats.avgResponseMinutes === null ? '' : ' min'}
                        accent="border-t-green-700"
                    />
                </section>

                <section className="grid gap-4 xl:grid-cols-[2fr_1fr]">
                    <Card className="gap-3 py-4">
                        <CardHeader className="flex-row flex-wrap items-start justify-between gap-3">
                            <div>
                                <CardTitle className="text-base">
                                    Tabuk City Real Time Map
                                </CardTitle>
                                <p className="text-xs text-muted-foreground">
                                    Tabuk City only ·{' '}
                                    {mapIncidents.length === 0
                                        ? 'no incident pins yet'
                                        : `${mapIncidents.length} incident${mapIncidents.length === 1 ? '' : 's'} pinned`}
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant={autoFocus ? 'default' : 'outline'}
                                    aria-pressed={autoFocus}
                                    onClick={toggleAutoFocus}
                                    className="min-h-11 sm:min-h-0"
                                >
                                    <span className="sm:hidden">
                                        Auto-focus
                                    </span>
                                    <span className="hidden sm:inline">
                                        Auto-focus on new incidents
                                    </span>
                                </Button>
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="relative">
                                <TabukMap
                                    incidents={mapIncidents}
                                    responders={mapResponders}
                                    trails={mapTrails}
                                    routes={mapRoutes}
                                    hospitals={mapHospitals}
                                    focus={focus}
                                    follow={follow}
                                />
                                <Button
                                    type="button"
                                    title="Zoom to the most recent active SOS incident"
                                    onClick={handleSosClick}
                                    className="absolute top-4 left-4 z-[1000] h-11 bg-red-600 font-semibold text-white hover:bg-red-700"
                                >
                                    SOS
                                    {sosActiveIncidents.length > 0 && (
                                        <span className="absolute -top-1 -right-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-900 px-1 text-xs font-bold text-white">
                                            {sosActiveIncidents.length}
                                        </span>
                                    )}
                                </Button>
                                <div className="absolute bottom-6 left-4 z-[1000] flex items-center gap-2 rounded-md bg-background/95 px-3 py-1.5 text-sm shadow">
                                    <span
                                        aria-hidden="true"
                                        className="size-2.5 rounded-full bg-green-600"
                                    />
                                    <b className="text-xs tracking-wide text-green-700 uppercase dark:text-green-400">
                                        Real time
                                    </b>
                                    <LiveClock />
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="gap-3 py-4">
                        <CardHeader>
                            <CardTitle className="text-base">
                                Road accident injuries (current month)
                            </CardTitle>
                            <p className="text-xs text-muted-foreground">
                                {stats.incidentsThisMonth} incident
                                {stats.incidentsThisMonth === 1 ? '' : 's'}{' '}
                                reported this month
                            </p>
                        </CardHeader>
                        <CardContent>
                            <InjuryPieChart slices={injuries} />
                        </CardContent>
                    </Card>
                </section>

                <Card className="gap-3 py-4">
                    <CardHeader className="flex-row flex-wrap items-center justify-between gap-2">
                        <div>
                            <CardTitle className="text-base">
                                Live responder tracking
                            </CardTitle>
                            <p className="text-xs text-muted-foreground">
                                Positions refresh every 5 seconds · grey marker
                                after 30 seconds without an update ·
                                straight-line distance and ETA
                            </p>
                        </div>
                        {selected && (
                            <span
                                className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium ${
                                    STATUS_STYLES[selected.status] ??
                                    'bg-muted text-muted-foreground'
                                }`}
                            >
                                {STATUS_LABELS[selected.status] ??
                                    selected.status}
                            </span>
                        )}
                    </CardHeader>
                    <CardContent className="grid gap-5 lg:grid-cols-[1fr_1.2fr]">
                        <div>
                            {selected ? (
                                <>
                                    <div className="text-sm">
                                        <div className="font-medium">
                                            {selected.reference_no} ·{' '}
                                            {ACCIDENT_LABELS[
                                                selected.accident_type
                                            ] ?? selected.accident_type}
                                        </div>
                                        <div className="text-muted-foreground">
                                            {selected.scene_location ?? '—'}
                                        </div>
                                        <div className="mt-3">
                                            Responder:{' '}
                                            <span className="font-medium">
                                                {selected.responder?.name ??
                                                    'Not reported yet'}
                                            </span>
                                        </div>
                                        <div className="mt-1 flex flex-wrap gap-4 text-muted-foreground">
                                            <span>
                                                Distance:{' '}
                                                {selected.distance_km !== null
                                                    ? `${selected.distance_km} km`
                                                    : '—'}
                                            </span>
                                            <span>
                                                ETA:{' '}
                                                {selected.eta_minutes !== null
                                                    ? `${selected.eta_minutes} min`
                                                    : '—'}
                                            </span>
                                        </div>
                                        {selected.hospital && (
                                            <div className="mt-1">
                                                Hospital:{' '}
                                                <span className="font-medium">
                                                    {selected.hospital.name}
                                                </span>
                                            </div>
                                        )}
                                    </div>

                                    {tracking.active.length > 1 && (
                                        <div className="mt-4 flex flex-wrap gap-2">
                                            {tracking.active.map((incident) => (
                                                <Button
                                                    key={incident.id}
                                                    type="button"
                                                    size="sm"
                                                    variant={
                                                        incident.id ===
                                                        selected.id
                                                            ? 'default'
                                                            : 'outline'
                                                    }
                                                    onClick={() =>
                                                        setSelectedId(
                                                            incident.id,
                                                        )
                                                    }
                                                >
                                                    {incident.reference_no}
                                                </Button>
                                            ))}
                                        </div>
                                    )}
                                </>
                            ) : delivered ? (
                                <div className="rounded-md bg-green-50 p-4 text-sm text-green-800 dark:bg-green-500/10 dark:text-green-200">
                                    <div className="font-semibold">
                                        Delivered to{' '}
                                        {delivered.delivered_hospital ??
                                            'hospital'}
                                    </div>
                                    <div className="mt-1 text-xs">
                                        {delivered.reference_no} resolved at{' '}
                                        {formatTime(delivered.resolved_at)}
                                    </div>
                                </div>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    No active incidents.
                                </p>
                            )}
                        </div>

                        <div>
                            <h3 className="mb-2 text-sm font-medium">
                                Status timeline
                            </h3>
                            {selected && selected.timeline.length > 0 ? (
                                <ol className="flex flex-col gap-3 text-sm">
                                    {selected.timeline.map((entry, index) => (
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
                                                    {formatTime(
                                                        entry.changed_at,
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
                        </div>
                    </CardContent>
                </Card>

                <section className="grid gap-4 xl:grid-cols-[2fr_1fr]">
                    <Card className="gap-3 py-4">
                        <CardHeader className="flex-row items-center justify-between">
                            <CardTitle className="text-base">
                                Real time incident reports
                            </CardTitle>
                            <Badge variant="outline">
                                {stats.incidentsThisMonth} this month
                            </Badge>
                        </CardHeader>
                        <CardContent className="overflow-x-auto">
                            <table className="w-full min-w-[560px] text-sm">
                                <thead>
                                    <tr className="text-left text-xs text-muted-foreground">
                                        <th className="py-2 pr-3 font-medium">
                                            ID
                                        </th>
                                        <th className="py-2 pr-3 font-medium">
                                            Accident type
                                        </th>
                                        <th className="py-2 pr-3 font-medium">
                                            Location
                                        </th>
                                        <th className="py-2 pr-3 font-medium">
                                            Casualties
                                        </th>
                                        <th className="py-2 pr-3 font-medium">
                                            Status
                                        </th>
                                        <th className="py-2 pr-3 font-medium">
                                            Responder
                                        </th>
                                        <th className="py-2 font-medium">
                                            On duty
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {recentIncidents.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={7}
                                                className="py-8 text-center text-muted-foreground"
                                            >
                                                No incident reports yet
                                            </td>
                                        </tr>
                                    ) : (
                                        recentIncidents.map((incident) => (
                                            <tr
                                                key={incident.id}
                                                className={`border-t border-border ${
                                                    noResponderIds.has(
                                                        incident.id,
                                                    )
                                                        ? 'bg-red-50 dark:bg-red-500/10'
                                                        : ''
                                                }`}
                                            >
                                                <td className="py-3 pr-3 align-top">
                                                    <div className="font-medium">
                                                        {incident.referenceNo}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {formatDateTime(
                                                            incident.reportedAt,
                                                        )}
                                                    </div>
                                                </td>
                                                <td className="py-3 pr-3 align-top">
                                                    {ACCIDENT_LABELS[
                                                        incident.accidentType
                                                    ] ?? incident.accidentType}
                                                </td>
                                                <td className="py-3 pr-3 align-top">
                                                    {incident.location ?? '—'}
                                                </td>
                                                <td className="py-3 pr-3 align-top tabular-nums">
                                                    {incident.casualtiesCount ??
                                                        'Unknown'}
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
                                                    {noResponderIds.has(
                                                        incident.id,
                                                    ) && (
                                                        <span className="ml-2 inline-flex rounded-full bg-red-600 px-2 py-0.5 text-xs font-semibold text-white">
                                                            No responder yet
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="py-3 pr-3 align-top">
                                                    {incident.responderName ??
                                                        'Waiting for responder'}
                                                </td>
                                                <td className="py-3 align-top">
                                                    {incident.onDuty ??
                                                        'No one on duty'}
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </CardContent>
                    </Card>

                                            <Card className="gap-3 py-4">
                        <CardHeader className="gap-2">
                            <CardTitle className="text-base">
                                Nearby hospitals
                            </CardTitle>
                            {showAllHospitals && (
                                <Input
                                    value={hospitalSearch}
                                    onChange={(event) =>
                                        setHospitalSearch(event.target.value)
                                    }
                                    placeholder="Search hospitals"
                                    aria-label="Search hospitals"
                                    className="h-8 text-sm"
                                />
                            )}
                        </CardHeader>
                        <CardContent>
                            {nearbyHospitals.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No hospitals inside Tabuk City on file.
                                </p>
                            ) : (
                                <>
                                    <ul
                                        className={`flex flex-col gap-2 text-sm ${
                                            showAllHospitals
                                                ? 'max-h-[320px] overflow-y-auto pr-1'
                                                : ''
                                        }`}
                                    >
                                        {(showAllHospitals
                                            ? nearbyHospitals.filter((hospital) =>
                                                  hospital.name
                                                      .toLowerCase()
                                                      .includes(
                                                          hospitalSearch.toLowerCase(),
                                                      ),
                                              )
                                            : nearbyHospitals.slice(0, 3)
                                        ).map((hospital) => (
                                            <li
                                                key={hospital.id}
                                                className="flex items-start justify-between gap-2 rounded-md border border-border/60 px-2 py-1.5"
                                            >
                                                <div className="min-w-0 flex-1">
                                                    <div className="truncate font-medium">
                                                        {hospital.name}
                                                    </div>
                                                    <div className="truncate text-xs text-muted-foreground">
                                                        {hospital.address ? (
                                                            hospital.address
                                                        ) : (
                                                            <span className="italic">
                                                                Address not set
                                                            </span>
                                                        )}
                                                        {hospital.phone ? (
                                                            <>
                                                                {' · '}
                                                                <a
                                                                    href={`tel:${hospital.phone}`}
                                                                    className="underline-offset-2 hover:underline"
                                                                >
                                                                    {hospital.phone}
                                                                </a>
                                                            </>
                                                        ) : null}
                                                    </div>
                                                </div>
                                                {hospital.distance !== null && (
                                                    <span className="shrink-0 text-xs tabular-nums text-muted-foreground">
                                                        {hospital.distance.toFixed(
                                                            1,
                                                        )}{' '}
                                                        km
                                                    </span>
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                    {nearbyHospitals.length > 3 && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            className="mt-2 h-8 px-2 text-xs"
                                            onClick={() => {
                                                setShowAllHospitals(
                                                    (current) => !current,
                                                );
                                                if (showAllHospitals) {
                                                    setHospitalSearch('');
                                                }
                                            }}
                                        >
                                            {showAllHospitals
                                                ? 'Show less'
                                                : `Show all (${nearbyHospitals.length})`}
                                        </Button>
                                    )}
                                </>
                            )}
                        </CardContent>
                    </Card>
                </section>
            </div>
        </>
    );
}

Dashboard.layout = (props: { currentTeam?: { slug: string } | null }) => ({
    breadcrumbs: [
        {
            title: 'TABUK RESQ',
            href: props.currentTeam ? dashboard(props.currentTeam.slug) : '/',
        },
    ],
});
