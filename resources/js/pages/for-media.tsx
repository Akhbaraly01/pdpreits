import { Head, Link } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Download, FileJson, FileSpreadsheet, Search } from 'lucide-react';
import { PublicLayout } from '@/layouts/PublicLayout';

type ElectionRow = {
    name: string;
    slug: string;
    type_label: string;
    status_label: string;
    election_date: string | null;
};

export default function ForMedia({ elections }: { elections: ElectionRow[] }) {
    const [query, setQuery] = useState('');

    const filtered = useMemo(() => {
        const needle = query.trim().toLowerCase();
        if (!needle) return elections;

        return elections.filter((election) =>
            `${election.name} ${election.type_label} ${election.status_label}`.toLowerCase().includes(needle),
        );
    }, [elections, query]);

    return (
        <PublicLayout>
            <Head title="For media" />
            <main id="main-content" className="container-page py-10">
                <div className="max-w-3xl">
                    <h1 className="text-3xl font-semibold tracking-tight">For media</h1>
                    <p className="mt-3 leading-relaxed text-muted">
                        Newsroom resources: downloadable standings for every election, how to cite
                        APM REITS figures, and where our methodology is published.
                    </p>
                </div>

                <section className="glass-card mt-8 rounded-3xl p-5 sm:p-7" aria-label="How to cite">
                    <h2 className="text-lg font-semibold">How to cite APM REITS figures</h2>
                    <p className="mt-2 text-sm leading-relaxed text-muted">
                        Cite the dataset, its basis and its generation time — for example:
                    </p>
                    <blockquote className="mt-3 rounded-2xl bg-foreground/[0.04] px-4 py-3 text-sm italic">
                        “Source: APM Realtime Election Intelligence Tracking System collation
                        (basis: live), generated 2026-12-21. Official declarations remain the
                        sole responsibility of INEC.”
                    </blockquote>
                    <p className="mt-3 text-sm leading-relaxed text-muted">
                        Every JSON download carries a ready-made citation string. Figures labelled
                        “live” are collated from verified polling-unit reports; figures labelled
                        “declared” reproduce official declarations. Demo data is labelled demo and
                        must never be reported as official results.
                    </p>
                </section>

                <section className="glass-card mt-6 rounded-3xl p-5 sm:p-7" aria-label="Download datasets">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 className="text-lg font-semibold">Download standings (CSV / JSON)</h2>
                        <label className="relative min-w-52 flex-1 sm:max-w-xs">
                            <span className="sr-only">Search elections</span>
                            <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted" aria-hidden="true" />
                            <input
                                value={query}
                                onChange={(event) => setQuery(event.target.value)}
                                placeholder="Search elections…"
                                className="w-full rounded-full border border-border bg-input py-2.5 pl-9 pr-3 text-sm text-foreground outline-none focus:border-primary"
                            />
                        </label>
                    </div>
                    {filtered.length === 0 ? (
                        <p className="mt-4 text-sm text-muted">No elections match “{query}”.</p>
                    ) : (
                        <ul className="mt-4 divide-y divide-border/60">
                            {filtered.map((election) => (
                                <li key={election.slug} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                    <div className="min-w-0">
                                        <p className="font-medium">{election.name}</p>
                                        <p className="text-xs text-muted">
                                            {election.type_label} · {election.status_label}
                                            {election.election_date ? ` · ${election.election_date}` : ''}
                                        </p>
                                    </div>
                                    <div className="flex shrink-0 gap-2">
                                        <a
                                            href={`/elections/${election.slug}/export.csv`}
                                            className="inline-flex min-h-11 items-center gap-1.5 rounded-full border border-border px-3.5 py-2 text-sm font-medium transition hover:border-primary hover:text-foreground"
                                        >
                                            <FileSpreadsheet className="size-4" aria-hidden="true" /> CSV
                                        </a>
                                        <a
                                            href={`/elections/${election.slug}/export.json`}
                                            className="inline-flex min-h-11 items-center gap-1.5 rounded-full border border-border px-3.5 py-2 text-sm font-medium transition hover:border-primary hover:text-foreground"
                                        >
                                            <FileJson className="size-4" aria-hidden="true" /> JSON
                                        </a>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="glass-card mt-6 rounded-3xl p-5 sm:p-7" aria-label="Methodology and coverage">
                    <h2 className="flex items-center gap-2 text-lg font-semibold">
                        <Download className="size-5 text-primary" aria-hidden="true" />
                        Methodology &amp; coverage
                    </h2>
                    <ul className="mt-3 space-y-2 text-sm">
                        <li>
                            <Link href="/coverage" className="inline-block py-1.5 font-medium text-primary hover:underline">
                                Reporting coverage by state
                            </Link>
                        </li>
                        <li>
                            <Link href="/faq" className="inline-block py-1.5 font-medium text-primary hover:underline">
                                FAQ &amp; media citations
                            </Link>
                        </li>
                        <li>
                            <Link href="/elections" className="inline-block py-1.5 font-medium text-primary hover:underline">
                                Election archive with provenance
                            </Link>
                        </li>
                        <li>
                            <Link href="/contact" className="inline-block py-1.5 font-medium text-primary hover:underline">
                                Contact the newsroom desk
                            </Link>
                        </li>
                    </ul>
                </section>
            </main>
        </PublicLayout>
    );
}
