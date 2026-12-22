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
import { Upload, Building2 } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import type { SharedProps } from '@/types';

type Election = { id: number; name: string };
type State = { id: number; name: string; code: string };
type GeoOption = { code: string; name: string };

type Props = {
    elections: Election[];
    states: State[];
    lgas: { id: number; name: string; state_id: number }[];
    assignment: Ec8Assignment;
    ballotOptions?: Record<string, BallotOption[]>;
};

const EC8_LABEL = 'EC8C — LGA Summary';
const EC8_PERMISSION = 'lga_summary.lga_summary.upload_ec8c';
const MAX_FILE_BYTES = 10 * 1024 * 1024;
const ALLOWED_TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

export default function AdminEc8c({ elections, states, lgas, assignment, ballotOptions = {} }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth?.user;
    const permissions = auth?.permissions ?? [];
    const canView = (permission: string) => permissions.includes(permission) || (auth?.is_super_admin ?? false);

    const [uploading, setUploading] = useState(false);
    const [tally, setTally] = useState(emptyTally);
    const [notes, setNotes] = useState('');
    const [uploadError, setUploadError] = useState('');
    const [selectedFile, setSelectedFile] = useState<File | null>(null);
    const [fileName, setFileName] = useState('');
    const [electionId, setElectionId] = useState('');
    const [stateId, setStateId] = useState('');
    const [lgaId, setLgaId] = useState('');
    const [totalWards, setTotalWards] = useState('');
    const [wardsReported, setWardsReported] = useState('');
    const [lgaOptions, setLgaOptions] = useState<GeoOption[]>([]);

    const locked = assignment.locked && assignment.level !== null;
    const lockState = locked;
    const lockLga = locked && assignment.level !== 'state';

    useEffect(() => {
        if (!locked) return;
        if (assignment.state_id) setStateId(String(assignment.state_id));
        if (assignment.lga_id) setLgaId(String(assignment.lga_id));
    }, [locked, assignment.state_id, assignment.lga_id]);

    useEffect(() => {
        setLgaOptions([]);
        if (!stateId) return;
        let active = true;
        const state = states.find((s) => String(s.id) === stateId);
        if (!state) return;
        api.get<GeoOption[]>(`/api/lgas?state=${encodeURIComponent(state.code)}`)
            .then((data) => active && setLgaOptions(data))
            .catch(() => undefined);
        return () => {
            active = false;
        };
    }, [stateId, states]);

    // Names from the server props are the source of truth for option labels;
    // the Geo API only supplies the canonical codes.
    const lgaSelectOptions = lgaOptions.length > 0
        ? lgaOptions.map((o) => {
            const prop = lgas.find((l) => l.name === o.name && String(l.state_id) === stateId);
            return { value: prop ? String(prop.id) : o.code, label: `${o.name} (${o.code})` };
        })
        : lgas.filter((l) => !stateId || String(l.state_id) === stateId).map((l) => ({ value: String(l.id), label: l.name }));

    if (!canView(EC8_PERMISSION)) {
        return (
            <AdminLayout title={EC8_LABEL}>
                <Head title={EC8_LABEL} />
                <div className="glass-card rounded-3xl p-8 shadow-sm">
                    <h2 className="text-xl font-semibold">{EC8_LABEL}</h2>
                    <p className="mt-2 text-muted-foreground">You do not have permission to upload EC8C forms.</p>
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

    const countsValid =
        totalWards.trim() !== '' &&
        wardsReported.trim() !== '' &&
        Number.isInteger(Number(totalWards)) &&
        Number.isInteger(Number(wardsReported)) &&
        Number(totalWards) >= 0 &&
        Number(wardsReported) >= 0 &&
        Number(wardsReported) <= Number(totalWards);

    const ballot = ballotOptions[electionId] ?? [];
    const ready = Boolean(electionId && lgaId && selectedFile && countsValid && tallyIsValid(tally, ballot));

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        if (!ready || uploading) return;
        setUploading(true);
        setUploadError('');

        const data = new FormData();
        data.append('election_id', electionId);
        data.append('lga_id', lgaId);
        data.append('total_wards', totalWards);
        data.append('wards_reported', wardsReported);
        appendTally(data, tally);
        data.append('evidence_file', selectedFile as File);
        if (notes.trim()) data.append('notes', notes.trim());

        router.post('/admin/ec8c', data, {
            forceFormData: true,
            preserveScroll: true,
            onFinish: () => setUploading(false),
            onSuccess: () => {
                setSelectedFile(null);
                setTally(emptyTally());
                setNotes('');
                setFileName('');
                setElectionId('');
                setTotalWards('');
                setWardsReported('');
            },
            onError: (errors) => {
                setUploadError(errors.lga_id ?? errors.evidence_file ?? errors.total_wards ?? errors.wards_reported ?? 'Upload failed. Please try again.');
            },
        });
    };

    return (
        <AdminLayout title={EC8_LABEL}>
            <Head title={EC8_LABEL} />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">Collation</p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">{EC8_LABEL}</h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    Upload the EC8C LGA Summary form. Evidence is stored privately.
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
                            <label className="mb-1 block text-sm font-medium" htmlFor="ec8c-election">Election</label>
                            <SearchSelect
                                id="ec8c-election"
                                value={electionId || null}
                                onChange={(value) => setElectionId(value ?? '')}
                                options={elections.map((el) => ({ value: String(el.id), label: el.name }))}
                                placeholder="Select election"
                                searchPlaceholder="Search elections…"
                                disabled={uploading}
                            />
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium" htmlFor="ec8c-state">
                                State {lockState && <Badge tone="neutral" size="sm" className="ml-1">Assigned</Badge>}
                            </label>
                            <SearchSelect
                                id="ec8c-state"
                                value={stateId || null}
                                onChange={(value) => { setStateId(value ?? ''); setLgaId(''); }}
                                options={states.map((s) => ({ value: String(s.id), label: `${s.name} (${s.code})` }))}
                                placeholder="Select state"
                                searchPlaceholder="Search states…"
                                disabled={uploading || lockState}
                            />
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium" htmlFor="ec8c-lga">
                                LGA {lockLga && <Badge tone="neutral" size="sm" className="ml-1">Assigned</Badge>}
                            </label>
                            <SearchSelect
                                id="ec8c-lga"
                                value={lgaId || null}
                                onChange={(value) => setLgaId(value ?? '')}
                                options={lgaSelectOptions.map((o) => ({ value: o.value, label: o.label }))}
                                placeholder={stateId ? 'Select LGA' : 'Select a state first'}
                                searchPlaceholder="Search LGAs…"
                                disabled={uploading || !stateId || lockLga}
                            />
                        </div>

                        <div className="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label className="mb-1 block text-sm font-medium" htmlFor="ec8c-total">Total wards in LGA</label>
                                <Input id="ec8c-total" type="number" min={0} max={100000} inputMode="numeric" value={totalWards} onChange={(e) => setTotalWards(e.target.value)} disabled={uploading} placeholder="0" />
                            </div>
                            <div>
                                <label className="mb-1 block text-sm font-medium" htmlFor="ec8c-reported">Wards reported</label>
                                <Input id="ec8c-reported" type="number" min={0} max={100000} inputMode="numeric" value={wardsReported} onChange={(e) => setWardsReported(e.target.value)} disabled={uploading} placeholder="0" />
                            </div>
                        </div>
                        {totalWards && wardsReported && Number(wardsReported) > Number(totalWards) && (
                            <p className="text-xs text-danger">Wards reported cannot exceed the LGA total.</p>
                        )}

                        <Ec8TallyFields idPrefix="ec8c" tally={tally} onChange={setTally} ballot={ballot} disabled={uploading} />

                        <div>
                            <label className="mb-1 block text-sm font-medium" htmlFor="ec8c-file">EC8C Evidence File</label>
                            <div className="flex items-center gap-3 rounded-2xl border border-border bg-input px-3 py-2">
                                <Upload className="h-4 w-4 shrink-0 text-muted-foreground" />
                                <Input
                                    id="ec8c-file"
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
                            <Building2 className="h-4 w-4" /> {uploading ? 'Uploading…' : 'Upload EC8C Form'}
                        </Button>
                    </div>
                </form>
            </div>
            <Ec8RecentUploads type="EC8C" />
        </AdminLayout>
    );
}
