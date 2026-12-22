import { Head, Link, usePage, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { MapPin, ChevronRight, ArrowLeft, Trophy, Activity, Users } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { PublicLayout } from '@/layouts/PublicLayout';
import type { SharedProps } from '@/types';
import * as maplibregl from 'maplibre-gl';
import 'maplibre-gl/dist/maplibre-gl.css';

type Feature = {
    type: string;
    id: string;
    level: string;
    code: string;
    name: string;
    latitude: number | null;
    longitude: number | null;
    center: [number, number] | null;
    reported_units: number;
    live_votes: number;
    leader: {
        name: string | null;
        party: { name: string | null; acronym: string | null; color: string | null } | null;
        votes: number | null;
    } | null;
    color: string | null;
    href?: string;
    state_code?: string;
    lga_code?: string;
    ward_code?: string;
    registered_voters?: number;
};

type Candidate = {
    id: number;
    name: string;
    party: { name: string | null; acronym: string | null; color: string | null } | null;
};

type Props = {
    election: {
        slug: string;
        name: string;
        type_label: string;
    };
    level: string;
    parentCode: string | null;
    center: [number, number];
    zoom: number;
    features: Feature[];
    candidates: Candidate[];
};

const levelLabels: Record<string, string> = {
    state: 'States',
    lga: 'Local Government Areas',
    ward: 'Wards',
    polling_unit: 'Polling Units',
};

const partyColor = (party: { color: string | null } | null): string => {
    return party?.color || '#64748b';
};

const numberFormatter = new Intl.NumberFormat('en-NG');

export default function MapPage({
    election,
    level,
    parentCode,
    center,
    zoom,
    features,
    candidates,
}: Props) {
    const { auth } = usePage<SharedProps>().props;
    const mapRef = useRef<any>(null);
    const containerRef = useRef<HTMLDivElement>(null);
    const [markers, setMarkers] = useState<any[]>([]);

    const apmCandidate = candidates.find(
        (c) => c.party?.acronym === 'APM',
    );

    useEffect(() => {
        if (!containerRef.current || mapRef.current) return;

        const map = new maplibregl.Map({
            container: containerRef.current,
            center,
            zoom,
            style:
                'https://demotiles.maplibre.org/style.json',
        });

        map.addControl(new maplibregl.NavigationControl());

        mapRef.current = map;

        return () => {
            markers.forEach((m) => m.remove());
            map.remove();
            mapRef.current = null;
        };
    }, []);

    useEffect(() => {
        if (!mapRef.current) return;

        markers.forEach((m) => m.remove());
        setMarkers([]);

        features.forEach((feature) => {
            if (!feature.center) return;

            const isApm = feature.leader?.party?.acronym === 'APM';
            const color = feature.color || '#12A150';
            const el = document.createElement('div');
            el.className = 'relative';
            el.innerHTML = `
              <div class="relative">
                <div class="marker-dot" style="background:${color}; width:10px; height:10px; border-radius:50%; border:2px solid white; box-shadow:0 1px 3px rgba(0,0,0,0.3);"></div>
                ${isApm ? '<div class="marker-ring" style="position:absolute; top:-4px; left:-4px; width:18px; height:18px; border-radius:50%; border:2px solid #12A150; opacity:0.6; animation:ping 2s cubic-bezier(0, 0, 0.2, 1) infinite;"></div>' : ''}
              </div>
            `;
            el.style.position = 'relative';

            const marker = new maplibregl.Marker({ element: el, anchor: 'bottom' })
                .setLngLat(feature.center)
                .setPopup(
                    new maplibregl.Popup({ offset: 25 })
                        .setHTML(`
                          <div style="min-width:200px; font-family:system-ui,-apple-system,sans-serif;">
                            <div style="font-weight:600; font-size:14px; margin-bottom:4px;">${feature.name}</div>
                            <div style="font-size:12px; color:#666; margin-bottom:6px;">
                              ${levelLabels[level] || level} · ${feature.code}
                            </div>
                            ${feature.leader ? `
                              <div style="font-size:12px; margin-bottom:2px;"><strong>Leading:</strong> ${feature.leader.name}</div>
                              <div style="font-size:12px; margin-bottom:4px;">
                                ${feature.leader.party?.acronym ? feature.leader.party.acronym + ' · ' : ''}
                                ${numberFormatter.format(feature.leader.votes ?? 0)} votes
                              </div>
                              ${feature.reported_units > 0 ? `<div style="font-size:12px; margin-bottom:4px; color:#12A150;"><strong>${feature.reported_units}</strong> unit${feature.reported_units !== 1 ? 's' : ''} reporting</div>` : ''}
                            ` : '<div style="font-size:12px; color:#999;">No results yet</div>'}
                            <div style="font-size:11px; color:#666; margin-top:6px; border-top:1px solid #eee; padding-top:4px;">Tap for details</div>
                          </div>
                        `)
                )
                .addTo(mapRef.current!);

            setMarkers((prev) => [...prev, marker]);
        });

        if (features.length > 0 && features[0].center) {
            mapRef.current?.flyTo({
                center: features[0].center as [number, number],
                zoom: level === 'polling_unit' ? 12 : zoom,
                duration: 1000,
            });
        }
    }, [features, level, zoom]);

    const handleMapClick = (feature: Feature) => {
        if (feature.level === 'polling_unit' && feature.href) {
            router.get(feature.href);
            return;
        }

        if (feature.level === 'state' && level !== 'state') {
            router.get(`/map?level=state&election=${election.slug}`);
            return;
        }

        if (feature.level === 'lga' && (level === 'state' || level === 'lga')) {
            router.get(`/map?level=lga&parent=${feature.code}&election=${election.slug}`);
            return;
        }

        if (feature.level === 'ward' && (level === 'lga' || level === 'ward')) {
            router.get(`/map?level=ward&parent=${feature.code}&election=${election.slug}`);
            return;
        }

        if (feature.level === 'polling_unit' && level === 'ward') {
            router.get(`/map?level=polling_unit&parent=${feature.code}&election=${election.slug}`);
            return;
        }
    };

    const canDrillDown = level !== 'polling_unit';

    return (
        <PublicLayout>
            <Head title={`Map · ${election.name}`} />

            <section className="relative flex min-h-screen flex-col">
                <div className="flex-1 relative w-full h-full">
                    <div ref={containerRef} className="w-full h-full" />
                </div>

                {/* Map controls overlay */}
                <div className="absolute top-4 left-4 z-20 flex flex-col gap-2">
                    <Link
                        href="/"
                        onClick={(e) => {
                            e.preventDefault();
                            router.get('/');
                        }}
                        className="flex items-center gap-2 rounded-xl bg-white/90 backdrop-blur border border-border/60 px-3 py-2 text-sm font-medium text-foreground shadow-sm transition hover:bg-white"
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Back to dashboard
                    </Link>

                    {canDrillDown && parentCode && level !== 'state' && (
                        <Link
                            href={`/map?level=${level === 'lga' ? 'state' : level === 'ward' ? 'lga' : 'ward'}&election=${election.slug}${level === 'state' ? '' : `&parent=${level === 'lga' ? '' : parentCode}`}`}
                            onClick={(e) => e.preventDefault()}
                            className="flex items-center gap-2 rounded-xl bg-white/90 backdrop-blur border border-border/60 px-3 py-2 text-sm font-medium text-foreground shadow-sm transition hover:bg-white"
                        >
                            <ChevronRight className="size-4 rotate-180" aria-hidden="true" />
                            {level === 'lga' ? 'Back to states' : level === 'ward' ? 'Back to LGAs' : 'Back to wards'}
                        </Link>
                    )}
                </div>

                {/* Info panel */}
                <div className="absolute bottom-4 right-4 z-20 w-80 max-w-[40vw] rounded-xl bg-white/90 backdrop-blur-md border border-border/60 shadow-xl overflow-hidden flex flex-col">
                    <div className="bg-primary px-4 py-3 flex items-center justify-between">
                        <h2 className="text-sm font-semibold text-primary-foreground">
                            {levelLabels[level] || level} · {election.name}
                        </h2>
                        <Badge tone="primary" size="sm">
                            {level.charAt(0).toUpperCase() + level.slice(1)}
                        </Badge>
                    </div>

                    <div className="overflow-y-auto max-h-96 p-4 space-y-4">
                        <div className="flex items-center gap-3 text-xs text-muted">
                            <Activity className="size-3.5 text-primary" aria-hidden="true" />
                            <span>{numberFormatter.format(features.length)} {levelLabels[level] || level} displayed</span>
                        </div>

                        {apmCandidate && (
                            <div className="rounded-lg border border-primary/20 bg-primary/5 p-3">
                                <div className="flex items-center gap-2 mb-2">
                                    <Trophy className="size-4 text-primary" aria-hidden="true" />
                                    <span className="text-sm font-semibold text-primary">
                                        APM Leading: {apmCandidate.name}
                                    </span>
                                </div>
                                <p className="text-xs text-primary/70">
                                    APM strongholds are highlighted with a pulsing ring on the map.
                                </p>
                            </div>
                        )}

                        <div className="space-y-2">
                            {features.slice(0, 10).map((feature) => (
                                <div
                                    key={feature.id}
                                    onClick={() => handleMapClick(feature)}
                                    className="cursor-pointer rounded-lg border border-border/60 bg-white/50 p-3 hover:bg-primary/5 transition group"
                                >
                                    <div className="flex items-center justify-between mb-1">
                                        <h3 className="text-sm font-semibold text-foreground group-hover:text-primary">
                                            {feature.name}
                                            <span className="ml-1 text-xs text-muted">{feature.code}</span>
                                        </h3>
                                        {feature.leader?.party?.acronym === 'APM' && (
                                            <Badge tone="primary" size="sm">
                                                APM
                                            </Badge>
                                        )}
                                    </div>
                                    {feature.leader ? (
                                        <div className="flex items-center justify-between text-xs text-muted">
                                            <span>
                                                {feature.leader.name}
                                                {feature.leader.party?.acronym && (
                                                    <span className="ml-1">· {feature.leader.party.acronym}</span>
                                                )}
                                            </span>
                                            <span className="font-mono tabular-nums">
                                                {numberFormatter.format(feature.leader.votes ?? 0)}
                                            </span>
                                        </div>
                                    ) : (
                                        <p className="text-xs text-muted">No results yet</p>
                                    )}
                                    <p className="text-[10px] text-muted mt-1">
                                        {feature.reported_units} unit reporting
                                    </p>
                                </div>
                            ))}
                            {features.length > 10 && (
                                <p className="text-xs text-muted text-center">
                                    +{features.length - 10} more {levelLabels[level] || level}
                                </p>
                            )}
                        </div>

                        <div className="border-t border-border/60 pt-3">
                            <p className="text-[10px] text-muted">
                                Tap a marker on the map for details.{' '}
                                {canDrillDown && <span>Click an area to drill down.</span>}
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <style>{`
              @keyframes ping {
                75%, 100% {
                  transform: scale(2);
                  opacity: 0;
                }
              }
            `}</style>
        </PublicLayout>
    );
}
