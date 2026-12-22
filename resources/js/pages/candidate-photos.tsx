import { Head, Link } from '@inertiajs/react';
import { Camera, ExternalLink } from 'lucide-react';
import { PublicLayout } from '@/layouts/PublicLayout';

type Photo = {
    path: string;
    credit: string | null;
    license: string | null;
    source_url: string | null;
    candidate: { id: number; name: string; running_mate: string | null } | null;
    party: { name: string | null; acronym: string | null; color: string | null } | null;
    election: { name: string | null; slug: string | null } | null;
};

function imageSrc(path: string): string {
    if (/^https?:\/\//.test(path) || path.startsWith('data:')) {
        return path;
    }

    return `/${path.replace(/^\//, '')}`;
}

export default function CandidatePhotos({
    photos,
    total_candidates,
    candidates_with_photos,
}: {
    photos: Photo[];
    total_candidates: number;
    candidates_with_photos: number;
}) {
    return (
        <PublicLayout>
            <Head title="Candidate photo library" />
            <main id="main-content" className="container-page py-10">
                <div className="max-w-3xl">
                    <h1 className="text-3xl font-semibold tracking-tight">Candidate photo library</h1>
                    <p className="mt-3 leading-relaxed text-muted">
                        Approved candidate photographs with full provenance — photographer credit,
                        licence and source for every image. {candidates_with_photos} of{' '}
                        {total_candidates.toLocaleString()} candidates currently have an approved
                        photo; the rest are shown with initials elsewhere on the site. No scraped
                        or unlicensed images are used.
                    </p>
                </div>

                {photos.length === 0 ? (
                    <div className="glass-card mt-8 rounded-3xl p-10 text-center">
                        <Camera className="mx-auto size-10 text-muted" aria-hidden="true" />
                        <h2 className="mt-4 text-base font-semibold">No approved photos yet</h2>
                        <p className="mx-auto mt-2 max-w-md text-sm leading-relaxed text-muted">
                            Photos enter this library only after approval with a credit, licence
                            and source recorded. Until then, candidates appear with initial avatars.
                        </p>
                        <Link href="/elections" className="mt-4 inline-block py-1.5 text-sm font-semibold text-primary hover:underline">
                            Browse candidates by election
                        </Link>
                    </div>
                ) : (
                    <div className="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        {photos.map((photo, index) => (
                            <figure key={`${photo.path}-${index}`} className="glass-card overflow-hidden rounded-3xl">
                                <img
                                    src={imageSrc(photo.path)}
                                    alt={photo.candidate?.name ? `Photograph of ${photo.candidate.name}` : 'Candidate photograph'}
                                    loading="lazy"
                                    className="aspect-[4/3] w-full bg-foreground/[0.04] object-cover"
                                />
                                <figcaption className="p-4">
                                    <p className="font-semibold">
                                        {photo.candidate?.name ?? 'Candidate'}
                                        {photo.party?.acronym && (
                                            <span className="ml-2 text-sm font-normal text-muted">{photo.party.acronym}</span>
                                        )}
                                    </p>
                                    {photo.election?.name && (
                                        <p className="mt-0.5 text-xs text-muted">{photo.election.name}</p>
                                    )}
                                    <p className="mt-2 text-xs leading-relaxed text-muted">
                                        {photo.credit ? <>Photo: {photo.credit}. </> : null}
                                        {photo.license ? <>Licence: {photo.license}. </> : null}
                                        {photo.source_url && (
                                            <a
                                                href={photo.source_url}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="inline-flex items-center gap-1 py-0.5 font-medium text-primary hover:underline"
                                            >
                                                Source <ExternalLink className="size-3" aria-hidden="true" />
                                            </a>
                                        )}
                                    </p>
                                </figcaption>
                            </figure>
                        ))}
                    </div>
                )}
            </main>
        </PublicLayout>
    );
}
