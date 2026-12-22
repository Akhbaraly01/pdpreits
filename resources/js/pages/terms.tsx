import { Head, Link } from '@inertiajs/react';
import { PublicLayout } from '@/layouts/PublicLayout';
import { Scale } from 'lucide-react';

type Section = { id: string; heading: string; paragraphs: string[] };

const SECTIONS: Section[] = [
    {
        id: 'scope',
        heading: 'Scope of use',
        paragraphs: [
            'APM REITS is an election observation and intelligence platform. It publishes source-linked, independently collated information about Nigerian elections for citizens, agents, analysts, and the press. Console accounts are issued by administrators and are not self-service.',
        ],
    },
    {
        id: 'no-declaration',
        heading: 'No unofficial winner declaration',
        paragraphs: [
            'Nothing on this platform declares or certifies an election winner. Only the Independent National Electoral Commission (INEC) can make official declarations. Figures shown here are independent observations, may be incomplete, and are labelled as such (including clearly marked demo data where enabled).',
        ],
    },
    {
        id: 'conduct',
        heading: 'Acceptable conduct',
        paragraphs: ['When using the platform you agree not to:'],
    },
    {
        id: 'auditing',
        heading: 'Auditing and location data',
        paragraphs: [
            'Console activity is audited for accountability: submissions, uploads, permission changes, and sign-ins are recorded against your account. Field submissions may include GPS coordinates captured with your consent, used to verify that a result was recorded at the correct polling unit.',
        ],
    },
    {
        id: 'evidence',
        heading: 'Evidence and accuracy',
        paragraphs: [
          'Uploaded forms and evidence are stored privately with checksums. You are responsible for the accuracy of what you submit; deliberately false submissions can be rejected and your access suspended. Verification decisions are recorded with reasons.',
        ],
    },
    {
        id: 'liability',
        heading: 'Liability',
        paragraphs: [
            'The platform is provided “as is” for observation purposes without warranties of fitness for any particular use. To the fullest extent permitted by law, APM REITS is not liable for decisions taken in reliance on independently collated figures. Nothing limits rights you have under Nigerian law, including the NDPA.',
        ],
    },
    {
        id: 'changes',
        heading: 'Changes',
        paragraphs: [
            'These terms may be updated as the platform evolves; the current version always applies. Continued use after changes means you accept the updated terms.',
        ],
    },
];

export default function Terms() {
    return (
        <PublicLayout>
            <Head title="Terms" />
            <main id="main-content" className="container-page py-10">
                <div className="mx-auto max-w-3xl">
                    <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">Legal</p>
                    <h1 className="mt-2 flex items-center gap-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                        <Scale className="h-8 w-8 text-primary" aria-hidden="true" /> Terms of use
                    </h1>
                    <p className="mt-3 text-sm leading-relaxed text-muted-foreground">
                        The rules for using APM REITS. Official results remain the sole responsibility of INEC.
                    </p>

                    <div className="mt-8 space-y-8">
                        {SECTIONS.map((section) => (
                            <section key={section.id} id={section.id} className="glass-card scroll-mt-24 rounded-3xl p-5 sm:p-6">
                                <h2 className="text-lg font-semibold text-foreground">{section.heading}</h2>
                                {section.paragraphs.map((paragraph) => (
                                    <p key={paragraph} className="mt-2 text-sm leading-relaxed text-muted-foreground">{paragraph}</p>
                                ))}
                                {section.id === 'conduct' && (
                                    <ul className="mt-3 list-disc space-y-1.5 pl-5 text-sm leading-relaxed text-muted-foreground">
                                        <li>Submit only results you actually recorded, from units you were assigned to.</li>
                                        <li>Do not attempt to access accounts, areas, or data outside your role or assignment.</li>
                                        <li>Do not scrape, overload, probe, or attempt to bypass the platform’s security controls.</li>
                                        <li>Do not upload malicious files or content you have no right to share.</li>
                                        <li>Do not use the platform to declare winners or spread fabricated figures.</li>
                                    </ul>
                                )}
                            </section>
                        ))}
                    </div>

                    <p className="mt-8 text-sm text-muted-foreground">
                        See also our <Link href="/privacy" className="font-medium text-primary hover:underline">privacy notice</Link> and <Link href="/contact" className="font-medium text-primary hover:underline">contact page</Link>.
                    </p>
                </div>
            </main>
        </PublicLayout>
    );
}
