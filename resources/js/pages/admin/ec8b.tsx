import { Head, usePage } from '@inertiajs/react';
import { useState, useEffect } from 'react';
import AdminLayout from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Select, SelectTrigger, SelectValue, SelectContent, SelectItem } from '@/components/ui/Select';
import { Badge } from '@/components/ui/Badge';
import { Upload, Map } from 'lucide-react';
import { router } from '@inertiajs/react';
import type { SharedProps } from '@/types';

type Election = { id: number; name: string };
type State = { id: number; name: string; code: string };
type Lga = { id: number; name: string; state_id: number };

type Props = {
    elections: Election[];
    states: State[];
    lgas: Lga[];
};

const EC8_LABEL = 'EC8B — Ward Summary';
const EC8_PERMISSION = 'ward_summary.ward_summary.upload_ec8b';

export default function AdminEc8b({ elections, states, lgas }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth?.user;
    const permissions = auth?.permissions ?? [];
    const canView = (permission: string) => permissions.includes(permission) || (auth?.is_super_admin ?? false);
    const [uploading, setUploading] = useState(false);
    const [uploadError, setUploadError] = useState('');
    const [selectedFile, setSelectedFile] = useState<File | null>(null);
    const [fileName, setFileName] = useState('');
    const [selectedStateId, setSelectedStateId] = useState<string>('');

    if (!canView(EC8_PERMISSION)) {
        return (
            <AdminLayout title={EC8_LABEL}>
            <Head title={EC8_LABEL} />

            {uploadError && (
                <div className="mb-4 rounded-xl border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger">{uploadError}</div>
            )}
                <div className="glass-card rounded-3xl p-8 shadow-sm">
                    <h2 className="text-xl font-semibold">{EC8_LABEL}</h2>
                    <p className="mt-2 text-muted-foreground">
                        You do not have permission to upload EC8B forms.
                    </p>
                </div>
            </AdminLayout>
        );
    }

    const lgasForState = (stateId: string) => lgas.filter((l) => String(l.state_id) === stateId);

    const handleFileChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0] ?? null;
        setSelectedFile(file);
        setFileName(file ? file.name : '');
    };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        const form = e.target as HTMLFormElement;
        const electionId = form.elements.namedItem('election_id') as HTMLSelectElement;
        const lgaId = form.elements.namedItem('lga_id') as HTMLSelectElement;
        const wardId = form.elements.namedItem('ward_id') as HTMLSelectElement;

        if (!electionId.value || !lgaId.value || !wardId.value || !selectedFile) return;

        setUploading(true);
        setUploadError('');
        try {
            const data = new FormData();
            data.append('election_id', electionId.value);
            data.append('lga_id', lgaId.value);
            data.append('ward_id', wardId.value);
            data.append('evidence_file', selectedFile);

            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

            const res = await fetch(route('admin.ec8b.store'), {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                },
                body: data,
            });

            const json = await res.json().catch(() => ({}));

            if (res.ok) {
                setSelectedFile(null);
                setFileName('');
                (form.elements.namedItem('election_id') as HTMLSelectElement).value = '';
                (form.elements.namedItem('lga_id') as HTMLSelectElement).value = '';
                (form.elements.namedItem('ward_id') as HTMLSelectElement).value = '';
                setSelectedStateId('');
                await router.get(route('admin.ec8b'), { preserveScroll: true });
            } else {
                setUploadError(json.message || 'Upload failed. Please try again.');
            }
        } catch {
            setUploadError('Upload failed. Please try again.');
        } finally {
            setUploading(false);
        }
    };

    return (
        <AdminLayout title={EC8_LABEL}>
            <Head title={EC8_LABEL} />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">
                    Collation
                </p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                    {EC8_LABEL}
                </h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    Upload the EC8B Ward Summary form. Evidence is stored privately.
                </p>
            </div>

            <div className="max-w-2xl glass-card rounded-3xl p-6 shadow-sm ring-1 ring-transparent">
                <form onSubmit={handleSubmit}>
                    <div className="space-y-4">
                        <div>
                            <label className="block text-sm font-medium mb-1">Election</label>
                            <select name="election_id" className="w-full h-11 rounded-xl border border-border bg-input px-3 py-2 text-sm text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/25">
                                <option value="">Select election</option>
                                {elections.map((el) => (
                                    <option key={el.id} value={String(el.id)}>
                                        {el.name}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="block text-sm font-medium mb-1">State</label>
                            <select name="state_id" onChange={(e) => setSelectedStateId(e.target.value)} className="w-full h-11 rounded-xl border border-border bg-input px-3 py-2 text-sm text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/25">
                                <option value="">Select state</option>
                                {states.map((s) => (
                                    <option key={s.id} value={String(s.id)}>
                                        {s.name} ({s.code})
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="block text-sm font-medium mb-1">LGA</label>
                            <select name="lga_id" disabled={!selectedStateId} className="w-full h-11 rounded-xl border border-border bg-input px-3 py-2 text-sm text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/25">
                                <option value="">Select LGA</option>
                                {lgasForState(selectedStateId).map((l) => (
                                    <option key={l.id} value={String(l.id)}>
                                        {l.name}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="block text-sm font-medium mb-1">Ward</label>
                            <select name="ward_id" disabled={!selectedStateId} className="w-full h-11 rounded-xl border border-border bg-input px-3 py-2 text-sm text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/25">
                                <option value="">Select ward</option>
                            </select>
                        </div>

                        <div>
                            <label className="block text-sm font-medium mb-1">EC8B Evidence File</label>
                            <div className="flex items-center gap-3 rounded-xl border border-border bg-input px-3 py-2">
                                <Upload className="h-4 w-4 text-muted-foreground" />
                                <Input type="file" accept=".pdf,.png,.jpg,.jpeg,.webp" onChange={handleFileChange} className="block w-full text-sm text-foreground file:mr-4 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-sm file:font-semibold file:bg-primary file:text-primary-foreground hover:file:bg-primary/90" />
                            </div>
                            {fileName && (
                                <p className="mt-1 text-xs text-muted-foreground">{fileName}</p>
                            )}
                        </div>

                        <Button type="submit" disabled={uploading} className="w-full bg-primary hover:bg-primary/90 text-primary-foreground px-4 py-2 rounded-xl font-semibold">
                            {uploading ? 'Uploading...' : 'Upload EC8B Form'}
                        </Button>
                    </div>
                </form>
            </div>
        </AdminLayout>
    );
}
