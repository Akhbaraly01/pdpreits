import { Head, Link, usePage } from '@inertiajs/react';
import { PublicLayout } from '@/layouts/PublicLayout';
import { ShieldCheck } from 'lucide-react';
import type { SharedProps } from '@/types';

type Section = { id: string; heading: string; paragraphs: string[]; bullets?: string[] };

const SECTIONS: Section[] = [
    {
        id: 'controller',
        heading: 'Who is responsible for your data',
        paragraphs: [
            'APM REITS (the APM Realtime Election Intelligence Tracking System) is the controller for the personal data described here. We process data to support independent, source-linked election observation in Nigeria, in line with the Nigeria Data Protection Act 2023 (NDPA).',
            'Questions, access requests, corrections, or complaints can be sent through the contact page or the support email in the footer.',
        ],
    },
    {
        id: 'data',
        heading: 'What we collect',
        paragraphs: ['We keep collection to what observation genuinely needs:'],
        bullets: [
            'Account data: name, email, phone, role, and placement (state, LGA, ward, polling unit) for officers and agents.',
            'Operational data: result submissions, collation forms, evidence files (such as signed EC8 forms), and audit entries recording who did what and when.',
            'Application data: volunteer applications and support messages you choose to send, including the details you type into those forms.',
            'Security data: session records, login timestamps, and hashed network identifiers used for rate limiting and abuse prevention.',
        ],
    },
    {
        id: 'basis',
        heading: 'Lawful basis and purpose',
        paragraphs: [
            'We process data to perform our public-interest observation mission, to operate accounts you are issued or apply for, to secure the platform, and to meet legal obligations. We do not sell personal data, run advertising profiles, or share data for commercial purposes.',
        ],
    },
    {
        id: 'minimisation',
        heading: 'Minimisation and special protection',
        paragraphs: [
            'Field agents are protected: public pages show aggregate results, never an agent’s personal contact details. Ballot secrecy is respected — we publish collated results and evidence metadata, not individual voter information. Sensitive identifiers (NIN, PVC number, passwords) are stored protected and never exposed in API responses or logs.',
        ],
    },
    {
        id: 'retention',
        heading: 'Retention',
        paragraphs: [
            'Operational records (submissions, evidence, audit trails) are retained for as long as needed for election integrity, dispute resolution, and legal requirements. Account data is kept while the account is active. Applications and messages are kept until reviewed and then for a limited support window. Expired session and cache data is pruned automatically.',
        ],
    },
    {
        id: 'rights',
        heading: 'Your rights',
        paragraphs: ['Under the NDPA you may request:'],
        bullets: [
            'Access to the personal data we hold about you and a description of how it is used.',
            'Correction of inaccurate data (you can edit your own profile details).',
            'Deletion or restriction where retention is no longer justified, subject to election-integrity and legal retention duties.',
            'Portability of data you provided, and objection to processing that is not legally required.',
        ],
    },
    {
        id: 'redress',
        heading: 'Redress',
        paragraphs: [
            'If you believe your data has been mishandled, contact us first through the contact page. If the issue is not resolved, you may complain to the Nigeria Data Protection Commission (NDPC).',
        ],
    },
    {
        id: 'security',
        heading: 'Security',
        paragraphs: [
            'Access is role-based and least-privilege, with time-limited grants where needed; sessions are regenerated at login; sensitive routes are audited; uploads are type- and size-checked; and transport is encrypted in production.',
        ],
    },
];

export default function Privacy() {
    const { props } = usePage<SharedProps>();
    const supportEmail = props.supportEmail;

    return (
        <PublicLayout>
            <Head title="Privacy" />
            <main id="main-content" className="container-page py-10">
                <div className="mx-auto max-w-3xl">
                    <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">Legal</p>
                    <h1 className="mt-2 flex items-center gap-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                        <ShieldCheck className="h-8 w-8 text-primary" aria-hidden="true" /> Privacy notice
                    </h1>
                    <p className="mt-3 text-sm leading-relaxed text-muted-foreground">
                        How APM REITS handles personal data under the Nigeria Data Protection Act 2023.
                    </p>

                    <nav aria-label="Sections" className="mt-6 flex flex-wrap gap-1.5">
                        {SECTIONS.map((section) => (
                            <a
                                key={section.id}
                                href={`#${section.id}`}
                                className="rounded-full border border-border/70 bg-card/70 px-3 py-1.5 text-xs font-medium text-muted-foreground backdrop-blur-md transition hover:text-foreground"
                            >
                                {section.heading}
                            </a>
                        ))}
                    </nav>

                    <div className="mt-8 space-y-8">
                        {SECTIONS.map((section) => (
                            <section key={section.id} id={section.id} className="glass-card scroll-mt-24 rounded-3xl p-5 sm:p-6">
                                <h2 className="text-lg font-semibold text-foreground">{section.heading}</h2>
                                {section.paragraphs.map((paragraph) => (
                                    <p key={paragraph} className="mt-2 text-sm leading-relaxed text-muted-foreground">{paragraph}</p>
                                ))}
                                {section.bullets && (
                                    <ul className="mt-3 list-disc space-y-1.5 pl-5 text-sm leading-relaxed text-muted-foreground">
                                        {section.bullets.map((bullet) => (
                                            <li key={bullet}>{bullet}</li>
                                        ))}
                                    </ul>
                                )}
                            </section>
                        ))}
                    </div>

                    <p className="mt-8 text-sm text-muted-foreground">
                        Need help with a request? Use the <Link href="/contact" className="font-medium text-primary hover:underline">contact form</Link>
                        {supportEmail ? <> or email <a className="font-medium text-primary hover:underline" href={`mailto:${supportEmail}`}>{supportEmail}</a></> : null}.
                        See also our <Link href="/terms" className="font-medium text-primary hover:underline">terms of use</Link>.
                    </p>
                </div>
            </main>
        </PublicLayout>
    );
}
