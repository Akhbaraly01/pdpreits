import { Head, router, usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Ec8RecentUploads } from '@/components/admin/ec8/Ec8RecentUploads';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Badge } from '@/components/ui/Badge';
import SearchSelect from '@/components/ui/SearchSelect';
import { Ec8AssignmentNotice, type Ec8Assignment } from '@/components/admin/ec8/Ec8AssignmentNotice';
import { Ec8TallyFields, appendTally, emptyTally, tallyIsValid, type BallotOption } from '@/components/admin/ec8/Ec8TallyFields';
import { api } from '@/lib/api';
import { Upload, Package } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import type { SharedProps } from '@/types';

type Election = { id: number; name: string };
type State = { id: number; name: string; code: string };
type GeoOption = { code: string; name: string };

type Props = {
    elections: Election[];
    states: State[];
    assignment: Ec8Assignment;
    pollingUnits?: unknown;
    ballotOptions?: Record<string, BallotOption[]>;
};

const EC8_LABEL = 'EC8A — Polling Unit Results';
const EC8_PERMISSION = 'polling_unit_results.polling_unit_results.upload_ec8a';
const MAX_FILE_BYTES = 10 * 1024 * 1024;
const ALLOWED_TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

export default function AdminEc8a({ elections, states, assignment, ballotOptions = {} }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth?.user;
    const permissions = auth?.permissions ?? [];
    const canView = (permission: string) => permissions.includes(permission) || (auth?.is_super_admin ?? false);

    const [uploading, setUploading] = useState(false);
    const [notes, setNotes] = useState('');
    const [uploadError, setUploadError] = useState('');
    const [selectedFile, setSelectedFile] = useState<File | null>(null);
    const [fileName, setFileName] = useState('');
    const [lgas, setLgas] = useState<GeoOption[]>([]);
    const [wards, setWards] = useState<GeoOption[]>([]);
    const [pus, setPus] = useState<{ id: number; code: string; name: string }[]>([]);
    const [electionId, setElectionId] = useState('');
    const [stateCode, setStateCode] = useState('');
    const [lgaCode, setLgaCode] = useState('');
    const [wardCode, setWardCode] = useState('');
    const [puId, setPuId] = useState('');
    const [tally, setTally] = useState(emptyTally);

    const locked = assignment.locked && assignment.level !== null;

    // Pre-fill a locked agent's assignment from their enrollment placement.
    // A ward/LGA/state agent uploads EC8A for units inside their area, so
    // only the chain down to their level is locked; deeper levels stay open.
    useEffect(() => {
        if (!locked) return;
        const byName = (list: GeoOption[], name: string | null) => list.find((o) => o.name === name)?.code ?? '';

        if (assignment.state_name) {
            const found = states.find((s) => s.name === assignment.state_name);
            if (found) setStateCode(found.code);
        }
        if (assignment.lga_name) setLgaCode((current) => current || byName(lgas, assignment.lga_name));
        if (assignment.ward_name) setWardCode((current) => current || byName(wards, assignment.ward_name));
        if (assignment.polling_unit_id) setPuId(String(assignment.polling_unit_id));
        // lgas/wards load asynchronously below; effects re-run when they change.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [locked, assignment.state_name, lgas, wards]);

    useEffect(() => {
        setLgas([]);
        setLgaCode((c) => (locked && assignment.lga_name ? c : ''));
        setWards([]);
        setWardCode((c) => (locked && assignment.ward_name ? c : ''));
        setPus([]);
        if (!locked) setPuId('');
        if (!stateCode) return;
        let active = true;
        api.get<GeoOption[]>(`/api/lgas?state=${encodeURIComponent(stateCode)}`)
            .then((data) => active && setLgas(data))
            .catch(() => undefined);
        return () => {
            active = false;
        };
    }, [stateCode, locked, assignment.lga_name, assignment.ward_name]);

    useEffect(() => {
        setWards([]);
        setWardCode((c) => (locked && assignment.ward_name ? c : ''));
        setPus([]);
        if (!locked) setPuId('');
        if (!lgaCode) return;
        let active = true;
        api.get<GeoOption[]>(`/api/wards?lga=${encodeURIComponent(lgaCode)}`)
            .then((data) => active && setWards(data))
            .catch(() => undefined);
        return () => {
            active = false;
        };
    }, [lgaCode, locked, assignment.ward_name]);

    useEffect(() => {
        setPus([]);
        if (!locked) setPuId('');
        if (!wardCode) return;
        let active = true;
        api.get<{ id: number; code: string; name: string }[]>(`/api/polling-units?ward=${encodeURIComponent(wardCode)}`)
            .then((data) => active && setPus(data))
            .catch(() => undefined);
        return () => {
            active = false;
        };
    }, [wardCode, locked]);

    if (!canView(EC8_PERMISSION)) {
        return (
            <AdminLayout title={EC8_LABEL}>
                <Head title={EC8_LABEL} />
                <div className="glass-card rounded-3xl p-8 shadow-sm">
                    <h2 className="text-xl font-semibold">{EC8_LABEL}</h2>
                    <p className="mt-2 text-muted-foreground">You do not have permission to upload EC8A forms.</p>
                </div>
            </AdminLayout>
        );
    }

    const handleFileChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0] ?? null;
        setUploadError('');
        if (file) {
            if (!ALLOWED_TYPES.includes(file.type)) {
                setUploadError('Only PDF, JPG, PNG, or WEBP files are accepted.');
                e.target.value = '';
                return;
            }
            if (file.size > MAX_FILE_BYTES) {
                setUploadError('File is too large. Maximum size is 10 MB.');
                e.target.value = '';
                return;
            }
        }
        setSelectedFile(file);
        setFileName(file ? `${file.name} (${(file.size / 1024 / 1024).toFixed(2)} MB)` : '');
    };

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        if (!electionId || !puId || !selectedFile || uploading) return;
        setUploading(true);
        setUploadError('');

        const data = new FormData();
        data.append('election_id', electionId);
        data.append('polling_unit_id', puId);
        appendTally(data, tally);
        data.append('evidence_file', selectedFile);
            if (notes.trim()) data.append('notes', notes.trim());

        router.post('/admin/ec8a', data, {
            forceFormData: true,
            preserveScroll: true,
            onFinish: () => setUploading(false),
            onSuccess: () => {
                setSelectedFile(null);
                setNotes('');
                setTally(emptyTally());
                setFileName('');
                setElectionId('');
                if (!assignment.locked) setPuId('');
            },
            onError: (errors) => {
                setUploadError(errors.polling_unit_id ?? errors.evidence_file ?? errors.election_id ?? 'Upload failed. Please try again.');
            },
        });
    };

    const lockState = locked;
    const lockLga = locked && (assignment.level === 'lga' || assignment.level === 'ward' || assignment.level === 'polling_unit');
    const lockWard = locked && (assignment.level === 'ward' || assignment.level === 'polling_unit');
    const lockPu = locked && assignment.level === 'polling_unit';

    const ballot = ballotOptions[electionId] ?? [];
    const ready = Boolean(electionId && puId && selectedFile && tallyIsValid(tally, ballot));

    return (
        <AdminLayout title={EC8_LABEL}>
            <Head title={EC8_LABEL} />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">Collation</p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">{EC8_LABEL}</h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    Upload the signed EC8A Presiding Officer form for a polling unit result. Evidence is stored privately.
                </p>
            </div>

            <div className="max-w-2xl glass-card rounded-3xl p-6 shadow-sm ring-1 ring-transparent">
                <Ec8AssignmentNotice assignment={assignment} />

                {uploadError && (
                    <div className="mb-4 rounded-xl border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger" role="alert">{uploadError}</div>
                )}

                <form onSubmit={handleSubmit}>
                    <div className="space-y-4">
                        <div>
                            <label className="mb-1 block text-sm font-medium" htmlFor="ec8a-election">Election</label>
                            <SearchSelect
                                id="ec8a-election"
                                value={electionId || null}
                                onChange={(value) => setElectionId(value ?? '')}
                                options={elections.map((el) => ({ value: String(el.id), label: el.name }))}
                                placeholder="Select election"
                                searchPlaceholder="Search elections…"
                                disabled={uploading}
                            />
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium" htmlFor="ec8a-state">
                                State {lockState && <Badge tone="neutral" size="sm" className="ml-1">Assigned</Badge>}
                            </label>
                            <SearchSelect
                                id="ec8a-state"
                                value={stateCode || null}
                                onChange={(value) => { setStateCode(value ?? ''); setLgaCode(''); setWardCode(''); setPuId(''); }}
                                options={states.map((s) => ({ value: s.code, label: `${s.name} (${s.code})` }))}
                                placeholder="Select state"
                                searchPlaceholder="Search states…"
                                disabled={uploading || lockState}
                            />
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium" htmlFor="ec8a-lga">
                                LGA {lockLga && <Badge tone="neutral" size="sm" className="ml-1">Assigned</Badge>}
                            </label>
                            <SearchSelect
                                id="ec8a-lga"
                                value={lgaCode || null}
                                onChange={(value) => { setLgaCode(value ?? ''); setWardCode(''); setPuId(''); }}
                                options={lgas.map((l) => ({ value: l.code, label: `${l.name} (${l.code})` }))}
                                placeholder={stateCode ? 'Select LGA' : 'Select a state first'}
                                searchPlaceholder="Search LGAs…"
                                disabled={uploading || !stateCode || lockLga}
                            />
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium" htmlFor="ec8a-ward">
                                Ward {lockWard && <Badge tone="neutral" size="sm" className="ml-1">Assigned</Badge>}
                            </label>
                            <SearchSelect
                                id="ec8a-ward"
                                value={wardCode || null}
                                onChange={(value) => { setWardCode(value ?? ''); setPuId(''); }}
                                options={wards.map((w) => ({ value: w.code, label: `${w.name} (${w.code})` }))}
                                placeholder={lgaCode ? 'Select ward' : 'Select an LGA first'}
                                searchPlaceholder="Search wards…"
                                disabled={uploading || !lgaCode || lockWard}
                            />
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium" htmlFor="ec8a-pu">
                                Polling Unit {lockPu && <Badge tone="neutral" size="sm" className="ml-1">Assigned</Badge>}
                            </label>
                            <SearchSelect
                                id="ec8a-pu"
                                value={puId || null}
                                onChange={(value) => setPuId(value ?? '')}
                                options={pus.map((pu) => ({ value: String(pu.id), label: `${pu.name} (${pu.code})`, keywords: pu.code }))}
                                placeholder={wardCode ? 'Select polling unit' : 'Select a ward first'}
                                searchPlaceholder="Search by polling unit name or code…"
                                disabled={uploading || !wardCode || lockPu}
                            />
                        </div>

                        <Ec8TallyFields idPrefix="ec8a" tally={tally} onChange={setTally} ballot={ballot} disabled={uploading} />

                        <div>
                            <label className="mb-1 block text-sm font-medium" htmlFor="ec8a-file">EC8A Evidence File</label>
                            <div className="flex items-center gap-3 rounded-2xl border border-border bg-input px-3 py-2">
                                <Upload className="h-4 w-4 shrink-0 text-muted-foreground" />
                                <Input
                                    id="ec8a-file"
                                    type="file"
                                    accept=".pdf,.png,.jpg,.jpeg,.webp"
                                    onChange={handleFileChange}
                                    disabled={uploading}
                                    className="block w-full text-sm text-foreground file:mr-4 file:rounded-full file:border-0 file:bg-primary file:px-4 file:py-2 file:text-sm file:font-semibold file:text-primary-foreground hover:file:bg-primary/90"
                                />
                            </div>
                            {fileName && <p className="mt-1 text-xs text-muted-foreground">{fileName}</p>}
                            <p className="mt-1 text-xs text-muted-foreground">PDF, JPG, PNG, or WEBP — maximum 10 MB.</p>
                        </div>

                                                <div>
                            <label className="mb-1 block text-sm font-medium" htmlFor="notes">Notes (optional)</label>
                            <textarea
                                id="notes"
                                rows={3}
                                maxLength={5000}
                                value={notes}
                                onChange={(e) => setNotes(e.target.value)}
                                disabled={uploading}
                                className="w-full rounded-2xl border border-border bg-input/80 px-4 py-3 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60"
                                placeholder="Anything unusual at this unit? (optional)"
                            />
                        </div>
<Button type="submit" disabled={!ready || uploading} className="btn-3d w-full rounded-full">
                            <Package className="h-4 w-4" /> {uploading ? 'Uploading…' : 'Upload EC8A Form'}
                        </Button>
                    </div>
                </form>
            </div>
            <Ec8RecentUploads type="EC8A" />
        </AdminLayout>
    );
}
