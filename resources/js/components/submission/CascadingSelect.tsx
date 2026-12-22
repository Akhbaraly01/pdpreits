import { useEffect, useRef, useState } from 'react';
import SearchSelect from '@/components/ui/SearchSelect';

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

    return (
        <div className={className}>
            <div className="grid gap-4 md:grid-cols-4">
                <div>
                    <label className="block text-sm font-medium text-muted mb-1">State</label>
                    <SearchSelect
                        value={state?.code ?? null}
                        onChange={(code) => handleSelect(states.find((s) => s.code === code) ?? null, 'state')}
                        options={states.map((s) => ({ value: s.code, label: s.name }))}
                        placeholder="Select State"
                        searchPlaceholder="Search states…"
                        disabled={Boolean(lockedStateCode)}
                    />
                    {lockedStateCode && (
                        <p className="mt-1 text-xs text-muted">
                            Locked to {lockedState?.name ?? lockedStateCode} for this election.
                        </p>
                    )}
                </div>

                <div>
                    <label className="block text-sm font-medium text-muted mb-1">LGA</label>
                    <SearchSelect
                        value={lga?.code ?? null}
                        onChange={(code) => handleSelect(lgas.find((l) => l.code === code) ?? null, 'lga')}
                        options={lgas.map((l) => ({ value: l.code, label: l.name }))}
                        placeholder="Select LGA"
                        searchPlaceholder="Search LGAs…"
                        disabled={! state}
                    />
                </div>

                <div>
                    <label className="block text-sm font-medium text-muted mb-1">Ward</label>
                    <SearchSelect
                        value={ward?.code ?? null}
                        onChange={(code) => handleSelect(wards.find((w) => w.code === code) ?? null, 'ward')}
                        options={wards.map((w) => ({ value: w.code, label: w.name }))}
                        placeholder="Select Ward"
                        searchPlaceholder="Search wards…"
                        disabled={! lga}
                    />
                </div>

                <div>
                    <label className="block text-sm font-medium text-muted mb-1">Polling Unit</label>
                    <SearchSelect
                        value={pollingUnit?.code ?? null}
                        onChange={(code) => handleSelect(pollingUnits.find((p) => p.code === code) ?? null, 'polling_unit')}
                        options={pollingUnits.map((p) => ({
                            value: p.code,
                            label: `${p.name} · ${p.code} (${Number(p.registered_voters) || 0} voters)`,
                            keywords: p.code,
                        }))}
                        placeholder="Select Polling Unit"
                        searchPlaceholder="Search by name, code or voters…"
                        disabled={! ward}
                    />
                </div>
            </div>

            {(loadingLgas || loadingWards || loadingPus) && (
                <p className="mt-2 text-xs text-muted italic">Loading options…</p>
            )}
        </div>
    );
}
