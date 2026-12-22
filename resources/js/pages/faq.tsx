import { Head, Link, router, usePage } from '@inertiajs/react';
import { PublicLayout } from '@/layouts/PublicLayout';
import { HelpCircle, Newspaper } from 'lucide-react';
import type { SharedProps } from '@/types';

type FaqRow = {
    id: number;
    category: string;
    question: string;
    answer: string;
};

type MediaRow = {
    id: number;
    outlet: string;
    title: string;
    url: string;
    published_at: string | null;
    excerpt: string | null;
};

type Props = {
    faqs: FaqRow[];
    categories: string[];
    activeCategory: string | null;
    media: MediaRow[];
};

export default function FaqPage({ faqs, categories, activeCategory, media }: Props) {
    const { props } = usePage<SharedProps>();
    void props;

    const groups = new Map<string, FaqRow[]>();
    for (const faq of faqs) {
        const bucket = groups.get(faq.category);
        if (bucket) bucket.push(faq);
        else groups.set(faq.category, [faq]);
    }

    return (
        <PublicLayout>
            <Head title="FAQ & Media" />
            <main id="main-content" className="container-page py-10">
                <div className="mx-auto max-w-3xl">
                    <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">Help & methodology</p>
                    <h1 className="mt-2 flex items-center gap-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                        <HelpCircle className="h-8 w-8 text-primary" aria-hidden="true" /> Frequently asked questions
                    </h1>
                    <p className="mt-3 text-sm leading-relaxed text-muted-foreground">
                        How APM REITS collects, verifies, and publishes election data — and what it does not do. Official declarations remain the sole responsibility of INEC.
                    </p>

                    <div className="mt-5 flex flex-wrap gap-1.5" role="group" aria-label="Filter by category">
                        <button
                            type="button"
                            onClick={() => router.get('/faq', {}, { preserveScroll: true })}
                            className={`btn-3d rounded-full px-4 py-2 text-xs font-semibold transition ${!activeCategory ? 'bg-primary text-primary-foreground shadow' : 'border border-border/70 bg-card/70 text-muted-foreground backdrop-blur-md hover:text-foreground'}`}
                        >
                            All
                        </button>
                        {categories.map((category) => (
                            <button
                                key={category}
                                type="button"
                                onClick={() => router.get('/faq', { category }, { preserveScroll: true })}
                                className={`btn-3d rounded-full px-4 py-2 text-xs font-semibold capitalize transition ${activeCategory === category ? 'bg-primary text-primary-foreground shadow' : 'border border-border/70 bg-card/70 text-muted-foreground backdrop-blur-md hover:text-foreground'}`}
                            >
                                {category}
                            </button>
                        ))}
                    </div>

                    {groups.size === 0 ? (
                        <div className="glass-card mt-6 rounded-3xl p-8 text-center text-sm text-muted-foreground">
                            No FAQs published yet. Check back soon, or <Link href="/contact" className="font-medium text-primary hover:underline">contact us</Link> with a question.
                        </div>
                    ) : (
                        <div className="mt-6 space-y-6">
                            {Array.from(groups, ([category, items]) => (
                                <section key={category} aria-labelledby={`faq-category-${category}`}>
                                    <h2 id={`faq-category-${category}`} className="text-sm font-semibold uppercase tracking-wide text-muted-foreground capitalize">{category}</h2>
                                    <div className="mt-3 space-y-3">
                                        {items.map((faq) => (
                                            <details key={faq.id} className="glass-card group rounded-2xl px-5 py-4">
                                                <summary className="cursor-pointer list-none text-sm font-semibold text-foreground [&::-webkit-details-marker]:hidden">
                                                    {faq.question}
                                                </summary>
                                                <p className="mt-2 whitespace-pre-line text-sm leading-relaxed text-muted-foreground">{faq.answer}</p>
                                            </details>
                                        ))}
                                    </div>
                                </section>
                            ))}
                        </div>
                    )}

                    {media.length > 0 && (
                        <section className="mt-10" aria-labelledby="media-heading">
                            <h2 id="media-heading" className="flex items-center gap-2 text-lg font-semibold text-foreground">
                                <Newspaper className="h-5 w-5 text-primary" aria-hidden="true" /> In the media
                            </h2>
                            <div className="mt-4 grid gap-3 sm:grid-cols-2">
                                {media.map((item) => (
                                    <a
                                        key={item.id}
                                        href={item.url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="glass-card lift-3d block rounded-2xl p-4"
                                    >
                                        <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{item.outlet}</p>
                                        <p className="mt-1 text-sm font-medium text-foreground">{item.title}</p>
                                        {item.excerpt && <p className="mt-1 line-clamp-3 text-xs leading-relaxed text-muted-foreground">{item.excerpt}</p>}
                                        {item.published_at && (
                                            <p className="mt-2 text-xs text-muted-foreground">
                                                {new Date(item.published_at).toLocaleDateString(undefined, { dateStyle: 'medium' })}
                                            </p>
                                        )}
                                    </a>
                                ))}
                            </div>
                        </section>
                    )}
                </div>
            </main>
        </PublicLayout>
    );
}
