import { useEffect, useMemo, useRef, useState } from 'react';
import {
    isInsideTabuk,
    TABUK_AREA,
    TABUK_BOUNDARY,
    TABUK_CENTER,
} from '@/lib/tabuk-boundary';
import { APP_TIME_ZONE } from '@/lib/datetime';

/** Browser key from the Google Cloud console, injected by Vite at build time. */
const GOOGLE_MAPS_API_KEY = import.meta.env.VITE_GOOGLE_MAPS_API_KEY as
    | string
    | undefined;

/** Zoom used before the map sizes itself to the city outline. */
const INITIAL_ZOOM = 12;
const MAX_ZOOM = 18;

/** Global callback the Google Maps loader invokes once its API is available. */
const MAPS_CALLBACK = '__tabukMapReady';

export type MapIncident = {
    id: number;
    referenceNo: string;
    accidentType: string;
    location: string | null;
    latitude: number;
    longitude: number;
    isSos: boolean;
    status: string;
    reporterName: string | null;
    reporterPhone: string | null;
    reportedAt: string | null;
    responderName: string | null;
    responderPhone: string | null;
    responderLocationAt: string | null;
    detailUrl: string;
};

export type MapResponder = {
    incidentId: number;
    name: string;
    phone: string | null;
    latitude: number;
    longitude: number;
    statusLabel: string;
    lastUpdateLabel: string;
    isStale: boolean;
};

export type MapRoute = {
    incidentId: number;
    points: { latitude: number; longitude: number }[];
    dashed?: boolean;
    distanceMeters?: number | null;
    durationSeconds?: number | null;
};

export type MapTrail = {
    incidentId: number;
    points: { latitude: number; longitude: number }[];
};

export type MapHospital = {
    incidentId: number;
    name: string;
    address: string | null;
    phone: string | null;
    latitude: number;
    longitude: number;
};

export type MapFocus = {
    latitude: number;
    longitude: number;
    zoom?: number;
    incidentId?: number;
    key: number | string;
};

export type MapFollow = {
    latitude: number;
    longitude: number;
    key: string;
};

type LatLngLiteral = { lat: number; lng: number };

type GoogleListener = {
    remove: () => void;
};

type GoogleLatLngBounds = {
    extend: (position: LatLngLiteral) => void;
};

type GoogleMap = {
    fitBounds: (
        bounds: GoogleLatLngBounds | LatLngBoundsLiteral,
        padding?: number,
    ) => void;
    getZoom: () => number | undefined;
    setOptions: (options: { minZoom?: number }) => void;
    panTo: (position: LatLngLiteral) => void;
    setZoom: (zoom: number) => void;
    addListener: (event: string, handler: () => void) => GoogleListener;
};

type LatLngBoundsLiteral = {
    north: number;
    south: number;
    east: number;
    west: number;
};

type GoogleMarker = {
    setMap: (map: GoogleMap | null) => void;
    setPosition: (position: LatLngLiteral) => void;
    setOptions: (options: Record<string, unknown>) => void;
    addListener: (event: string, handler: () => void) => GoogleListener;
};

type GoogleInfoWindow = {
    setContent: (content: string) => void;
    open: (options: { map: GoogleMap; anchor: GoogleMarker }) => void;
    close: () => void;
};

type GooglePolygon = {
    setMap: (map: GoogleMap | null) => void;
};

type GooglePolyline = {
    setMap: (map: GoogleMap | null) => void;
};

type GoogleMapsNamespace = {
    Map: new (
        element: HTMLElement,
        options: Record<string, unknown>,
    ) => GoogleMap;
    Marker: new (options: Record<string, unknown>) => GoogleMarker;
    InfoWindow: new (options?: { maxWidth?: number }) => GoogleInfoWindow;
    Polygon: new (options: Record<string, unknown>) => GooglePolygon;
    Polyline: new (options: Record<string, unknown>) => GooglePolyline;
    LatLngBounds: new () => GoogleLatLngBounds;
    Animation: {
        DROP: number;
        BOUNCE: number;
    };
};

type GoogleMapsWindow = Window & {
    google?: { maps?: GoogleMapsNamespace };
    __tabukMapReady?: () => void;
};

let googleMapsPromise: Promise<GoogleMapsNamespace> | null = null;

/**
 * Load the Google Maps JavaScript API once, for every map on the page.
 */
function loadGoogleMaps(): Promise<GoogleMapsNamespace> {
    if (googleMapsPromise) {
        return googleMapsPromise;
    }

    googleMapsPromise = new Promise<GoogleMapsNamespace>((resolve, reject) => {
        const googleWindow = window as GoogleMapsWindow;
        const alreadyLoaded = googleWindow.google?.maps;

        if (alreadyLoaded) {
            resolve(alreadyLoaded);

            return;
        }

        if (!GOOGLE_MAPS_API_KEY) {
            googleMapsPromise = null;
            reject(new Error('Google Maps API key is not configured'));

            return;
        }

        googleWindow.__tabukMapReady = () => {
            const namespace = googleWindow.google?.maps;

            if (namespace) {
                resolve(namespace);
            } else {
                reject(new Error('Google Maps did not expose its API'));
            }
        };

        const script = document.createElement('script');
        script.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(
            GOOGLE_MAPS_API_KEY,
        )}&v=weekly&loading=async&callback=${MAPS_CALLBACK}`;
        script.async = true;
        script.onerror = () => reject(new Error('Could not load Google Maps'));
        document.head.append(script);
    }).catch((error: unknown) => {
        googleMapsPromise = null;

        throw error;
    });

    return googleMapsPromise;
}

function escapeHtml(value: string): string {
    return value.replace(
        /[&<>"']/g,
        (character) =>
            ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;',
            })[character] ?? character,
    );
}

const ACCIDENT_LABELS: Record<string, string> = {
    motorcycle_collision: 'Motorcycle collision',
    vehicle_collision: 'Vehicle collision',
    pedestrian_hit: 'Pedestrian hit',
    hit_and_run: 'Hit and run',
    other: 'Other',
};

function formatPopupTime(value: string | null): string | null {
    if (!value) {
        return null;
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return date.toLocaleString('en-PH', {
        timeZone: APP_TIME_ZONE,
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
}

function infoRow(label: string, value: string | null): string {
    if (!value) {
        return '';
    }

    return `<div style="margin-top:6px"><div style="color:#6b7280;font-size:11px;text-transform:uppercase;letter-spacing:0.04em">${escapeHtml(
        label,
    )}</div><div style="color:#374151;font-size:13px">${escapeHtml(value)}</div></div>`;
}

function wrapPopup(body: string): string {
    return `<div style="color:#111827;background:#ffffff;max-width:260px;line-height:1.4;font-family:ui-sans-serif,system-ui,sans-serif">${body}</div>`;
}

function buildIncidentContent(incident: MapIncident): string {
    const parts: string[] = [];
    const typeLabel =
        ACCIDENT_LABELS[incident.accidentType] ?? incident.accidentType;

    parts.push(
        `<div style="font-weight:600;color:#111827;font-size:14px">${escapeHtml(
            typeLabel,
        )} &middot; ${escapeHtml(incident.referenceNo)}</div>`,
    );

    if (incident.isSos) {
        parts.push(
            `<div style="color:#dc2626;font-size:12px;font-weight:600;margin-top:2px">SOS</div>`,
        );
    }

    parts.push(
        infoRow(
            'Status',
            incident.status
                ? incident.status.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase())
                : null,
        ),
    );
    parts.push(
        infoRow(
            'Reporter',
            [incident.reporterName, incident.reporterPhone]
                .filter(Boolean)
                .join(' · ') || null,
        ),
    );
    parts.push(infoRow('Location', incident.location));
    parts.push(infoRow('Reported', formatPopupTime(incident.reportedAt)));
    parts.push(
        infoRow(
            'Responder',
            [incident.responderName, incident.responderPhone]
                .filter(Boolean)
                .join(' · ') || null,
        ),
    );
    parts.push(
        infoRow('Last update', formatPopupTime(incident.responderLocationAt)),
    );
    parts.push(
        `<div style="margin-top:8px"><a href="${escapeHtml(
            incident.detailUrl,
        )}" target="_blank" rel="noopener noreferrer" style="color:#2563eb;font-size:13px;text-decoration:underline">View details</a></div>`,
    );

    return wrapPopup(parts.join(''));
}

function withRouteInfo(
    content: string,
    routeInfo?: {
        distanceMeters: number | null;
        durationSeconds: number | null;
    } | null,
): string {
    if (
        !routeInfo ||
        (routeInfo.distanceMeters == null &&
            routeInfo.durationSeconds == null)
    ) {
        return content;
    }

    const distanceKm =
        routeInfo.distanceMeters != null
            ? (routeInfo.distanceMeters / 1000).toFixed(1)
            : null;
    const etaMinutes =
        routeInfo.durationSeconds != null
            ? Math.max(1, Math.round(routeInfo.durationSeconds / 60))
            : null;
    const value = [
        distanceKm != null ? `${distanceKm} km` : null,
        etaMinutes != null ? `${etaMinutes} min` : null,
    ]
        .filter(Boolean)
        .join(' · ');

    const row = `<div style="margin-top:6px;color:#1d4ed8;font-size:12px;font-weight:600">Route: ${escapeHtml(
        value,
    )}</div>`;
    const closingIndex = content.lastIndexOf('</div>');

    if (closingIndex === -1) {
        return content + row;
    }

    return (
        content.slice(0, closingIndex) + row + content.slice(closingIndex)
    );
}

function buildResponderContent(responder: MapResponder): string {
    const parts: string[] = [];

    parts.push(
        `<div style="font-weight:600;color:#111827;font-size:14px">${escapeHtml(
            responder.name,
        )}</div>`,
    );
    parts.push(infoRow('Phone', responder.phone));
    parts.push(
        infoRow(
            'Status',
            responder.statusLabel.replace(/^Status:\s*/i, '') || null,
        ),
    );
    parts.push(
        infoRow(
            'Last update',
            responder.lastUpdateLabel.replace(/^Last update:\s*/i, '') || null,
        ),
    );

    if (responder.isStale) {
        parts.push(
            `<div style="margin-top:6px;color:#b45309;font-size:12px">No position update for over 30 seconds</div>`,
        );
    }

    return wrapPopup(parts.join(''));
}

function buildHospitalContent(hospital: MapHospital): string {
    const parts: string[] = [];

    parts.push(
        `<div style="font-weight:600;color:#111827;font-size:14px">${escapeHtml(
            hospital.name,
        )}</div>`,
    );
    parts.push(infoRow('Address', hospital.address));
    parts.push(infoRow('Phone', hospital.phone));

    return wrapPopup(parts.join(''));
}

/**
 * Tabuk City map, clamped to the city limit: the view cannot be dragged or
 * zoomed out of the municipal boundary, and only incidents inside the outline
 * are pinned.
 */
export function TabukMap({
    incidents,
    responders = [],
    trails = [],
    routes = [],
    hospitals = [],
    focus = null,
    follow = null,
}: {
    incidents: MapIncident[];
    responders?: MapResponder[];
    trails?: MapTrail[];
    routes?: MapRoute[];
    hospitals?: MapHospital[];
    focus?: MapFocus | null;
    follow?: MapFollow | null;
}) {
    const containerRef = useRef<HTMLDivElement>(null);
    const mapRef = useRef<GoogleMap | null>(null);
    const mapsRef = useRef<GoogleMapsNamespace | null>(null);
    const markersRef = useRef<Map<number, GoogleMarker>>(new Map());
    const responderMarkersRef = useRef<Map<number, GoogleMarker>>(new Map());
    const hospitalMarkersRef = useRef<Map<number, GoogleMarker>>(new Map());
    const polylinesRef = useRef<GooglePolyline[]>([]);
    const infoWindowRef = useRef<GoogleInfoWindow | null>(null);
    const contentRef = useRef<Map<number, string>>(new Map());
    const routeInfoRef = useRef<Map<number, { distanceMeters: number | null; durationSeconds: number | null }>>(new Map());
    const responderContentRef = useRef<Map<number, string>>(new Map());
    const hospitalContentRef = useRef<Map<number, string>>(new Map());
    const knownIncidentIdsRef = useRef<Set<number>>(new Set());
    const lastFocusKeyRef = useRef<number | string | null>(null);
    const lastFollowKeyRef = useRef<string | null>(null);
    const [isReady, setIsReady] = useState(false);
    const [hasFailed, setHasFailed] = useState(false);

    const cityIncidents = useMemo(
        () =>
            incidents.filter((incident) =>
                isInsideTabuk(incident.latitude, incident.longitude),
            ),
        [incidents],
    );

    useEffect(() => {
        const map = new Map<
            number,
            { distanceMeters: number | null; durationSeconds: number | null }
        >();
        routes.forEach((route) => {
            map.set(route.incidentId, {
                distanceMeters: route.distanceMeters ?? null,
                durationSeconds: route.durationSeconds ?? null,
            });
        });
        routeInfoRef.current = map;
    }, [routes]);

    useEffect(() => {
        let isCancelled = false;

        void loadGoogleMaps()
            .then((maps) => {
                if (isCancelled || !containerRef.current || mapRef.current) {
                    return;
                }

                const map = new maps.Map(containerRef.current, {
                    center: {
                        lat: TABUK_CENTER[0],
                        lng: TABUK_CENTER[1],
                    },
                    zoom: INITIAL_ZOOM,
                    maxZoom: MAX_ZOOM,
                    // Hard clamp: the city's bounding box cannot be left.
                    restriction: {
                        latLngBounds: {
                            north: TABUK_AREA[1][0],
                            south: TABUK_AREA[0][0],
                            east: TABUK_AREA[1][1],
                            west: TABUK_AREA[0][1],
                        } satisfies LatLngBoundsLiteral,
                        strictBounds: true,
                    },
                    mapTypeControl: false,
                    streetViewControl: false,
                    fullscreenControl: true,
                    clickableIcons: false,
                    gestureHandling: 'greedy',
                });

                // The real municipal outline, not a rectangle.
                new maps.Polygon({
                    map,
                    paths: TABUK_BOUNDARY.map(([latitude, longitude]) => ({
                        lat: latitude,
                        lng: longitude,
                    })),
                    strokeColor: '#14213d',
                    strokeWeight: 2,
                    strokeOpacity: 0.8,
                    fillColor: '#14213d',
                    fillOpacity: 0.06,
                    clickable: false,
                });

                // Start on the whole city, and forbid zooming further out.
                const cityBounds = new maps.LatLngBounds();
                TABUK_BOUNDARY.forEach(([latitude, longitude]) =>
                    cityBounds.extend({ lat: latitude, lng: longitude }),
                );
                map.fitBounds(cityBounds, 12);

                const clampMinZoom = map.addListener('idle', () => {
                    const zoom = map.getZoom();

                    if (zoom !== undefined) {
                        map.setOptions({ minZoom: zoom });
                    }

                    clampMinZoom.remove();
                });

                mapsRef.current = maps;
                mapRef.current = map;
                setIsReady(true);
            })
            .catch(() => {
                if (!isCancelled) {
                    setHasFailed(true);
                }
            });

        return () => {
            isCancelled = true;
            markersRef.current = new Map();
            responderMarkersRef.current = new Map();
            hospitalMarkersRef.current = new Map();
            polylinesRef.current = [];
            infoWindowRef.current?.close();
            infoWindowRef.current = null;
            contentRef.current = new Map();
            responderContentRef.current = new Map();
            hospitalContentRef.current = new Map();
            knownIncidentIdsRef.current = new Set();
            lastFocusKeyRef.current = null;
            lastFollowKeyRef.current = null;
            mapRef.current = null;
            mapsRef.current = null;
            containerRef.current?.replaceChildren();
        };
    }, []);

    /**
     * Incident pins. Newly arrived pins drop in; existing ones stay put so the
     * three-second tracking refresh never disturbs the view.
     */
    useEffect(() => {
        const maps = mapsRef.current;
        const map = mapRef.current;

        if (!isReady || !maps || !map) {
            return;
        }

        markersRef.current.forEach((marker) => marker.setMap(null));
        markersRef.current = new Map();
        contentRef.current = new Map();
        hospitalContentRef.current = new Map();

        const infoWindow = new maps.InfoWindow({ maxWidth: 320 });
        infoWindowRef.current = infoWindow;

        cityIncidents.forEach((incident) => {
            const isNew = !knownIncidentIdsRef.current.has(incident.id);
            knownIncidentIdsRef.current.add(incident.id);

            const content = buildIncidentContent(incident);

            contentRef.current.set(incident.id, content);

            const marker = new maps.Marker({
                map,
                position: {
                    lat: incident.latitude,
                    lng: incident.longitude,
                },
                title: incident.referenceNo,
                animation: isNew ? maps.Animation.DROP : undefined,
            });

            marker.addListener('click', () => {
                const routeInfo = routeInfoRef.current.get(incident.id);
                infoWindow.setContent(withRouteInfo(content, routeInfo));
                infoWindow.open({ map, anchor: marker });
            });

            markersRef.current.set(incident.id, marker);
        });
    }, [isReady, cityIncidents]);

    /**
     * Follow the responder of the incident being tracked.
     */
    useEffect(() => {
        const map = mapRef.current;

        if (!isReady || !map || !follow) {
            lastFollowKeyRef.current = null;

            return;
        }

        if (lastFollowKeyRef.current === follow.key) {
            return;
        }

        lastFollowKeyRef.current = follow.key;

        map.panTo({ lat: follow.latitude, lng: follow.longitude });

        if ((map.getZoom() ?? 0) < 15) {
            map.setZoom(15);
        }
    }, [isReady, follow]);

    /**
     * Pan and zoom to a newly reported incident and open its callout. Declared
     * after the follow effect so a fresh report wins over tracking.
     */
    useEffect(() => {
        const map = mapRef.current;
        const infoWindow = infoWindowRef.current;

        if (!isReady || !map || !focus) {
            return;
        }

        if (lastFocusKeyRef.current === focus.key) {
            return;
        }

        lastFocusKeyRef.current = focus.key;

        map.panTo({ lat: focus.latitude, lng: focus.longitude });
        map.setZoom(focus.zoom ?? 16);

        if (focus.incidentId === undefined) {
            return;
        }

        const marker = markersRef.current.get(focus.incidentId);
        const content = contentRef.current.get(focus.incidentId);
        const routeInfo = focus.incidentId
            ? routeInfoRef.current.get(focus.incidentId)
            : null;

        if (marker && content && infoWindow) {
            infoWindow.setContent(withRouteInfo(content, routeInfo));
            infoWindow.open({ map, anchor: marker });
        }
    }, [isReady, focus]);

    /**
     * Responder markers, their breadcrumb trails, and hospital destinations.
     */
    useEffect(() => {
        const maps = mapsRef.current;
        const map = mapRef.current;

        if (!isReady || !maps || !map) {
            return;
        }

        const activeResponderIds = new Set<number>();

        responders.forEach((responder) => {
            activeResponderIds.add(responder.incidentId);

            const position = {
                lat: responder.latitude,
                lng: responder.longitude,
            };
            const content = buildResponderContent(responder);

            responderContentRef.current.set(responder.incidentId, content);

            // A stale crew keeps its last known position but is greyed out so a
            // dispatcher never mistakes it for a live fix.
            const style = {
                title: `Responder: ${responder.name}`,
                label: {
                    text: 'R',
                    color: responder.isStale ? '#374151' : '#ffffff',
                    fontSize: '11px',
                    fontWeight: '700',
                },
                opacity: responder.isStale ? 0.5 : 1,
                zIndex: responder.isStale ? 5 : 10,
            };

            const existing = responderMarkersRef.current.get(
                responder.incidentId,
            );

            if (existing) {
                existing.setPosition(position);
                existing.setOptions(style);
            } else {
                const marker = new maps.Marker({
                    map,
                    position,
                    ...style,
                });

                marker.addListener('click', () => {
                    const infoWindow = infoWindowRef.current;

                    if (!infoWindow) {
                        return;
                    }

                    infoWindow.setContent(
                        responderContentRef.current.get(responder.incidentId) ??
                            '',
                    );
                    infoWindow.open({ map, anchor: marker });
                });

                responderMarkersRef.current.set(responder.incidentId, marker);
            }
        });

        responderMarkersRef.current.forEach((marker, incidentId) => {
            if (!activeResponderIds.has(incidentId)) {
                marker.setMap(null);
                responderMarkersRef.current.delete(incidentId);
            }
        });

        const activeHospitalIds = new Set<number>();

        hospitals.forEach((hospital) => {
            activeHospitalIds.add(hospital.incidentId);

            const position = {
                lat: hospital.latitude,
                lng: hospital.longitude,
            };
            const existing = hospitalMarkersRef.current.get(
                hospital.incidentId,
            );

            const content = buildHospitalContent(hospital);
            hospitalContentRef.current.set(hospital.incidentId, content);

            if (existing) {
                existing.setPosition(position);
            } else {
                const marker = new maps.Marker({
                    map,
                    position,
                    title: `Hospital: ${hospital.name}`,
                    label: 'H',
                    zIndex: 9,
                });

                marker.addListener('click', () => {
                    const infoWindow = infoWindowRef.current;

                    if (!infoWindow) {
                        return;
                    }

                    infoWindow.setContent(
                        hospitalContentRef.current.get(hospital.incidentId) ?? '',
                    );
                    infoWindow.open({ map, anchor: marker });
                });

                hospitalMarkersRef.current.set(hospital.incidentId, marker);
            }
        });

        hospitalMarkersRef.current.forEach((marker, incidentId) => {
            if (!activeHospitalIds.has(incidentId)) {
                marker.setMap(null);
                hospitalMarkersRef.current.delete(incidentId);
            }
        });

        polylinesRef.current.forEach((polyline) => polyline.setMap(null));
        polylinesRef.current = trails
            .filter((trail) => trail.points.length > 1)
            .map(
                (trail) =>
                    new maps.Polyline({
                        map,
                        path: trail.points.map((point) => ({
                            lat: point.latitude,
                            lng: point.longitude,
                        })),
                        strokeColor: '#f97316',
                        strokeOpacity: 0.9,
                        strokeWeight: 2,
                    }),
            );

        // The run still to be driven: responder to the incident, then the
        // incident to the hospital the patient is being taken to.
        routes.forEach((route) => {
            if (route.points.length < 2) {
                return;
            }

            polylinesRef.current.push(
                new maps.Polyline({
                    map,
                    path: route.points.map((point) => ({
                        lat: point.latitude,
                        lng: point.longitude,
                    })),
                    strokeColor: route.dashed ? '#6b7280' : '#1d4ed8',
                    strokeOpacity: route.dashed ? 0 : 0.75,
                    strokeWeight: route.dashed ? 2 : 4,
                    ...(route.dashed
                        ? {
                              icons: [
                                  {
                                      icon: {
                                          path: 'M 0,-1 0,1',
                                          strokeOpacity: 0.7,
                                          scale: 2,
                                      },
                                      offset: '0',
                                      repeat: '8px',
                                  },
                              ],
                          }
                        : {}),
                }),
            );
        });
    }, [isReady, responders, trails, routes, hospitals]);

    return (
        <div className="relative h-[60vh] min-h-[300px] overflow-hidden rounded-lg border border-border bg-muted sm:h-[380px] sm:min-h-0">
            <div ref={containerRef} className="size-full" />
            {hasFailed && (
                <div className="absolute inset-0 grid place-items-center p-6 text-center text-sm text-muted-foreground">
                    The map could not be loaded. Check the Google Maps API key
                    and the connection to Google Maps.
                </div>
            )}
        </div>
    );
}
