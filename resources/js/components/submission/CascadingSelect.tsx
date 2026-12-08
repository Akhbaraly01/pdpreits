import { useEffect, useRef, useState } from 'react';

export type GeoOption = {
    code: string;
    name: string;
    id?: number;
    [key: string]: unknown;
};

export type GeoSelection = {
    state: GeoOption | null;
    lga: GeoOption | null;
    ward: GeoOption | null;
    polling_unit: GeoOption | null;
};

type CascadingSelectProps = {
    states: GeoOption[];
    onSelect: (selection: GeoSelection) => void;
    className?: string;
    lockedStateCode?: string | null;
};

export function CascadingSelect({
    states,
    onSelect,
    className,
    lockedStateCode = null,
}: CascadingSelectProps) {
    const lockedState = lockedStateCode
        ? states.find((s) => s.code === lockedStateCode) ?? null
        : null;

    const [state, setState] = useState<GeoOption | null>(lockedState);
    const [lga, setLga] = useState<GeoOption | null>(null);
    const [ward, setWard] = useState<GeoOption | null>(null);
    const [pollingUnit, setPollingUnit] = useState<GeoOption | null>(null);

    const [lgas, setLgas] = useState<GeoOption[]>([]);
    const [wards, setWards] = useState<GeoOption[]>([]);
    const [pollingUnits, setPollingUnits] = useState<GeoOption[]>([]);

    const [loadingLgas, setLoadingLgas] = useState(false);
    const [loadingWards, setLoadingWards] = useState(false);
    const [loadingPus, setLoadingPus] = useState(false);

    const onSelectRef = useRef(onSelect);
    useEffect(() => {
        onSelectRef.current = onSelect;
    });

    useEffect(() => {
        const next = lockedStateCode
            ? states.find((s) => s.code === lockedStateCode) ?? null
            : null;

        setState((current) => (next?.code === current?.code ? current : next));
    }, [lockedStateCode, states]);

    useEffect(() => {
        setLga(null);
        setWard(null);
        setPollingUnit(null);
        setLgas([]);
        setWards([]);
        setPollingUnits([]);
        onSelectRef.current({ state, lga: null, ward: null, polling_unit: null });
    }, [state]);

    useEffect(() => {
        setWard(null);
        setPollingUnit(null);
        setWards([]);
        setPollingUnits([]);
        onSelectRef.current({ state, lga, ward: null, polling_unit: null });
    }, [lga, state]);

    useEffect(() => {
        setPollingUnit(null);
        setPollingUnits([]);
        onSelectRef.current({ state, lga, ward, polling_unit: null });
    }, [ward, state, lga]);

    useEffect(() => {
        onSelectRef.current({ state, lga, ward, polling_unit: pollingUnit });
    }, [pollingUnit, state, lga, ward]);

    const fetchLgas = async () => {
        if (! state) return;
        setLoadingLgas(true);
        try {
            const res = await fetch(`/api/lgas?state=${encodeURIComponent(state.code)}`);
            const data = await res.json();
            setLgas(data);
        } catch {
            setLgas([]);
        } finally {
            setLoadingLgas(false);
        }
    };

    const fetchWards = async () => {
        if (! lga) return;
        setLoadingWards(true);
        try {
            const res = await fetch(`/api/wards?lga=${encodeURIComponent(lga.code)}`);
            const data = await res.json();
            setWards(data);
        } catch {
            setWards([]);
        } finally {
            setLoadingWards(false);
        }
    };

    const fetchPollingUnits = async () => {
        if (! ward) return;
        setLoadingPus(true);
        try {
            const res = await fetch(`/api/polling-units?ward=${encodeURIComponent(ward.code)}`);
            const data = await res.json();
            setPollingUnits(data);
        } catch {
            setPollingUnits([]);
        } finally {
            setLoadingPus(false);
        }
    };

    useEffect(() => {
        if (state) fetchLgas();
    }, [state]);

    useEffect(() => {
        if (lga) fetchWards();
    }, [lga]);

    useEffect(() => {
        if (ward) fetchPollingUnits();
    }, [ward]);

    const handleSelect = (option: GeoOption | null, field: keyof GeoSelection) => {
        if (field === 'state') setState(option);
        if (field === 'lga') setLga(option);
        if (field === 'ward') setWard(option);
        if (field === 'polling_unit') setPollingUnit(option);
    };

    const selectClass =
        'w-full rounded-2xl border border-border bg-card px-4 py-3 text-sm text-foreground outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:cursor-not-allowed disabled:opacity-50';

    return (
        <div className={className}>
            <div className="grid gap-4 md:grid-cols-4">
                <div>
                    <label className="block text-sm font-medium text-muted mb-1">State</label>
                    <select
                        value={state?.code ?? ''}
                        onChange={(e) => {
                            const val = e.target.value;
                            handleSelect(states.find((s) => s.code === val) ?? null, 'state');
                        }}
                        disabled={Boolean(lockedStateCode)}
                        className={selectClass}
                    >
                        <option value="">Select State</option>
                        {states.map((s) => (
                            <option key={s.code} value={s.code}>
                                {s.name}
                            </option>
                        ))}
                    </select>
                    {lockedStateCode && (
                        <p className="mt-1 text-xs text-muted">
                            Locked to {lockedState?.name ?? lockedStateCode} for this election.
                        </p>
                    )}
                </div>

                <div>
                    <label className="block text-sm font-medium text-muted mb-1">LGA</label>
                    <select
                        value={lga?.code ?? ''}
                        onChange={(e) => {
                            const val = e.target.value;
                            handleSelect(lgas.find((l) => l.code === val) ?? null, 'lga');
                        }}
                        disabled={! state}
                        className={selectClass}
                    >
                        <option value="">Select LGA</option>
                        {lgas.map((l) => (
                            <option key={l.code} value={l.code}>
                                {l.name}
                            </option>
                        ))}
                    </select>
                </div>

                <div>
                    <label className="block text-sm font-medium text-muted mb-1">Ward</label>
                    <select
                        value={ward?.code ?? ''}
                        onChange={(e) => {
                            const val = e.target.value;
                            handleSelect(wards.find((w) => w.code === val) ?? null, 'ward');
                        }}
                        disabled={! lga}
                        className={selectClass}
                    >
                        <option value="">Select Ward</option>
                        {wards.map((w) => (
                            <option key={w.code} value={w.code}>
                                {w.name}
                            </option>
                        ))}
                    </select>
                </div>

                <div>
                    <label className="block text-sm font-medium text-muted mb-1">Polling Unit</label>
                    <select
                        value={pollingUnit?.code ?? ''}
                        onChange={(e) => {
                            const val = e.target.value;
                            handleSelect(
                                pollingUnits.find((p) => p.code === val) ?? null,
                                'polling_unit',
                            );
                        }}
                        disabled={! ward}
                        className={selectClass}
                    >
                        <option value="">Select Polling Unit</option>
                        {pollingUnits.map((p) => (
                            <option key={p.code} value={p.code}>
                                {p.name} · {p.code} ({Number(p.registered_voters) || 0} voters)
                            </option>
                        ))}
                    </select>
                </div>
            </div>

            {(loadingLgas || loadingWards || loadingPus) && (
                <p className="mt-2 text-xs text-muted italic">Loading options…</p>
            )}
        </div>
    );
}
