import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { PublicLayout } from '@/layouts/PublicLayout';
import { Upload, FileText, ShieldCheck } from 'lucide-react';

type Submission = {
    id: number;
    reference: string;
    election: string | null;
    polling_unit: string | null;
    polling_unit_code: string | null;
    status: string;
};

type Props = {
    submissions: Submission[];
};

export default function EvidenceUpload({ submissions }: Props) {
    const [selectedSubmissionId, setSelectedSubmissionId] = useState<number | null>(null);
    const [selectedFile, setSelectedFile] = useState<File | null>(null);
    const [fileName, setFileName] = useState('');
    const [capturedAt, setCapturedAt] = useState('');
    const [gpsLatitude, setGpsLatitude] = useState('');
    const [gpsLongitude, setGpsLongitude] = useState('');
    const [isPublic, setIsPublic] = useState(false);
    const [uploading, setUploading] = useState(false);
    const [uploadError, setUploadError] = useState('');

    const handleFileChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0] ?? null;
        setSelectedFile(file);
        setFileName(file ? file.name : '');
    };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!selectedSubmissionId || !selectedFile) return;

        setUploading(true);
        setUploadError('');
        try {
            const data = new FormData();
            data.append('submission_id', selectedSubmissionId.toString());
            data.append('file', selectedFile);
            data.append('captured_at', capturedAt);
            data.append('gps_latitude', gpsLatitude);
            data.append('gps_longitude', gpsLongitude);
            data.append('is_public', isPublic ? '1' : '0');

            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

            const res = await fetch('/evidence', {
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
                setSelectedSubmissionId(null);
                setSelectedFile(null);
                setFileName('');
                setCapturedAt('');
                setGpsLatitude('');
                setGpsLongitude('');
                setIsPublic(false);
                await router.get(`/submission/${selectedSubmissionId}`, {
                    preserveScroll: true,
                });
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
        <PublicLayout>
            <Head title="Upload Evidence" />

            {uploadError && (
                <div className="mb-4 rounded-xl border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger">{uploadError}</div>
            )}

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted">
                    Evidence Upload
                </p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                    Upload Signed EC8A Form
                </h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted">
                    Upload the signed Presiding Officer (EC8A) form as evidence for a polling-unit result
                    submission. The file will be stored with a SHA-256 checksum for integrity verification.
                </p>
            </div>

            <div className="glass rounded-3xl p-6 mb-8">
                <h2 className="text-lg font-semibold mb-4">1. Select Submission</h2>
                <p className="text-sm text-muted mb-3">
                    Choose a pending or under-review submission to attach evidence to.
                </p>
                <select
                    value={selectedSubmissionId ?? ''}
                    onChange={(e) => setSelectedSubmissionId(parseInt(e.target.value, 10) || null)}
                    className="w-full max-w-md rounded-2xl border border-border bg-card px-4 py-3 text-sm text-foreground outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/25"
                >
                    <option value="">Choose a submission</option>
                    {submissions.map((s) => (
                        <option key={s.id} value={s.id}>
                            {s.reference} â€” {s.polling_unit} ({s.status})
                        </option>
                    ))}
                </select>
                {selectedSubmissionId && (
                    <div className="mt-3 rounded-xl border border-primary/20 bg-primary/5 px-4 py-3">
                        <div className="flex items-start gap-3">
                            <FileText className="mt-0.5 size-4 text-primary" aria-hidden="true" />
                            <div>
                                <p className="text-sm font-semibold">
                                    {submissions.find((s) => s.id === selectedSubmissionId)?.reference}
                                </p>
                                <p className="text-xs text-muted">
                                    {submissions.find((s) => s.id === selectedSubmissionId)?.polling_unit}
                                </p>
                            </div>
                        </div>
                    </div>
                )}
            </div>

            <div className="glass rounded-3xl p-6 mb-8">
                <h2 className="text-lg font-semibold mb-4">2. Upload File</h2>
                <p className="text-sm text-muted mb-3">
                    Upload the signed EC8A form (PDF or image). Maximum 10 MB.
                </p>

                <div className="border border-border rounded-2xl p-6 text-center hover:border-primary/50 transition cursor-pointer group">
                    <input
                        id="file-input"
                        type="file"
                        accept=".pdf,.png,.jpg,.jpeg,.webp"
                        onChange={handleFileChange}
                        className="hidden"
                    />
                    <label htmlFor="file-input" className="flex flex-col items-center justify-center gap-3 w-full">
                        <Upload className="size-8 text-muted group-hover:text-primary transition" aria-hidden="true" />
                        {fileName ? (
                            <p className="text-sm font-medium">{fileName}</p>
                        ) : (
                            <p className="text-sm text-muted">Click to upload or drag and drop</p>
                        )}
                        <p className="text-xs text-muted">PDF, PNG, JPG â€” max 10 MB</p>
                    </label>
                </div>
            </div>

            <div className="glass rounded-3xl p-6 mb-8">
                <h2 className="text-lg font-semibold mb-4">3. Additional Details</h2>
                <div className="grid gap-4 md:grid-cols-2">
                    <div>
                        <label className="block text-sm font-medium text-muted mb-1">Captured At</label>
                        <Input
                            type="datetime-local"
                            value={capturedAt}
                            onChange={(e) => setCapturedAt(e.target.value)}
                            className="w-full"
                        />
                    </div>
                    <div>
                        <label className="block text-sm font-medium text-muted mb-1">GPS Latitude</label>
                        <Input
                            type="number"
                            step="any"
                            value={gpsLatitude}
                            onChange={(e) => setGpsLatitude(e.target.value)}
                            placeholder="e.g. 7.5629"
                            className="w-full"
                        />
                    </div>
                    <div>
                        <label className="block text-sm font-medium text-muted mb-1">GPS Longitude</label>
                        <Input
                            type="number"
                            step="any"
                            value={gpsLongitude}
                            onChange={(e) => setGpsLongitude(e.target.value)}
                            placeholder="e.g. 4.5200"
                            className="w-full"
                        />
                    </div>
                    <div className="flex items-end">
                        <label className="flex items-center gap-2 cursor-pointer">
                            <input
                                type="checkbox"
                                checked={isPublic}
                                onChange={(e) => setIsPublic(e.target.checked)}
                                className="rounded border-border text-primary focus:ring-primary"
                            />
                            <span className="text-sm text-muted">Make evidence publicly viewable</span>
                        </label>
                    </div>
                </div>
                <p className="mt-2 text-xs text-muted">
                    Files are stored with a SHA-256 checksum for integrity verification.
                </p>
            </div>

            <div className="bg-primary/5 rounded-3xl p-4 mb-8 border border-primary/10">
                <div className="flex items-start gap-3">
                    <ShieldCheck className="mt-0.5 size-5 text-success" aria-hidden="true" />
                    <div>
                        <h3 className="text-sm font-semibold">Integrity Verification</h3>
                        <p className="text-xs text-muted mt-1">
                            Every uploaded file is hashed with SHA-256 at upload time. The hash is
                            stored immutably and can be used to verify the file has not been altered.
                        </p>
                    </div>
                </div>
            </div>

            <form onSubmit={handleSubmit}>
                <Button
                    type="submit"
                    disabled={
                        !selectedSubmissionId ||
                        !selectedFile ||
                        uploading
                    }
                    className="w-full md:w-auto"
                >
                    <Upload className="size-4" aria-hidden="true" />
                    {uploading ? 'Uploadingâ€¦' : 'Upload Evidence File'}
                </Button>
            </form>
        </PublicLayout>
    );
}

