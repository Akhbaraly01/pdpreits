import { type FormEvent, useState } from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { AlertCircle, ArrowLeft, Eye, EyeOff, ShieldCheck } from 'lucide-react';
import { Button, buttonStyles } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { Input } from '@/components/ui/Input';
import { PublicLayout } from '@/layouts/PublicLayout';
import type { SharedProps } from '@/types';

type LoginProps = {
    status?: string | null;
};

export default function Login({ status }: LoginProps) {
    const { demoMode, supportEmail } = usePage<SharedProps>().props;
    const [showPassword, setShowPassword] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        post('/login', {
            onFinish: () => reset('password'),
        });
    }

    return (
        <PublicLayout>
            <Head title="Sign in" />

            <section className="container-page py-14 sm:py-20">
                <div className="mx-auto grid max-w-5xl gap-8 lg:grid-cols-[1.05fr_1fr]">
                    <div className="hidden flex-col justify-between rounded-3xl bg-primary p-10 text-primary-foreground lg:flex">
                        <div>
                            <Badge className="bg-white/15 text-white">
                                <ShieldCheck className="size-3.5" aria-hidden="true" />
                                Private access
                            </Badge>
                            <h1 className="mt-6 text-balance text-4xl font-semibold tracking-tight">
                                The situation room for verified reporting.
                            </h1>
                            <p className="mt-4 max-w-sm text-sm leading-relaxed text-primary-foreground/80">
                                Review submissions, verify evidence and follow live coverage. Accounts are provisioned
                                by administrators.
                            </p>
                        </div>
                        <div className="mt-14 space-y-3 text-sm text-primary-foreground/80">
                            <p>Session activity is audited for accountability.</p>
                            <p>Official results remain the sole responsibility of INEC.</p>
                        </div>
                    </div>

                    <div className="glass-strong rounded-3xl p-6 sm:p-8">
                        <Link
                            href="/"
                            className="inline-flex items-center gap-2 text-sm font-medium text-muted transition hover:text-foreground"
                        >
                            <ArrowLeft className="size-4" aria-hidden="true" />
                            Back to home
                        </Link>

                        <h2 className="mt-6 text-2xl font-semibold tracking-tight">Sign in</h2>
                        <p className="mt-2 text-sm text-muted">
                            Use the credentials issued to you by the platform administrators.
                        </p>

                        {status && (
                            <p className="mt-4 rounded-xl border border-success/25 bg-success/10 px-3 py-2 text-sm text-success">
                                {status}
                            </p>
                        )}

                        {demoMode && (
                            <p className="mt-4 rounded-xl border border-warning/25 bg-warning/10 px-3 py-2 text-sm text-warning">
                                Demo mode is enabled. Sample data is labelled and never presented as official.
                            </p>
                        )}

                        <form onSubmit={submit} className="mt-6 space-y-5" noValidate>
                            <div>
                                <label htmlFor="email" className="mb-1.5 block text-sm font-medium">
                                    Email address
                                </label>
                                <Input
                                    id="email"
                                    name="email"
                                    type="email"
                                    autoComplete="username"
                                    autoFocus
                                    required
                                    value={data.email}
                                    onChange={(event) => setData('email', event.target.value)}
                                    aria-invalid={Boolean(errors.email)}
                                    aria-describedby={errors.email ? 'email-error' : undefined}
                                    placeholder="you@organisation.org"
                                />
                                {errors.email && (
                                    <p id="email-error" className="mt-1.5 flex items-center gap-1.5 text-sm text-danger">
                                        <AlertCircle className="size-4" aria-hidden="true" />
                                        {errors.email}
                                    </p>
                                )}
                            </div>

                            <div>
                                <label htmlFor="password" className="mb-1.5 block text-sm font-medium">
                                    Password
                                </label>
                                <div className="relative">
                                    <Input
                                        id="password"
                                        name="password"
                                        type={showPassword ? 'text' : 'password'}
                                        autoComplete="current-password"
                                        required
                                        value={data.password}
                                        onChange={(event) => setData('password', event.target.value)}
                                        aria-invalid={Boolean(errors.password)}
                                        aria-describedby={errors.password ? 'password-error' : undefined}
                                        className="pr-12"
                                        placeholder="Your password"
                                    />
                                    <button
                                        type="button"
                                        onClick={() => setShowPassword((visible) => !visible)}
                                        className="absolute inset-y-0 right-0 grid w-11 place-items-center rounded-r-xl text-muted transition hover:text-foreground"
                                        aria-label={showPassword ? 'Hide password' : 'Show password'}
                                        aria-pressed={showPassword}
                                    >
                                        {showPassword ? (
                                            <EyeOff className="size-4" aria-hidden="true" />
                                        ) : (
                                            <Eye className="size-4" aria-hidden="true" />
                                        )}
                                    </button>
                                </div>
                                {errors.password && (
                                    <p id="password-error" className="mt-1.5 flex items-center gap-1.5 text-sm text-danger">
                                        <AlertCircle className="size-4" aria-hidden="true" />
                                        {errors.password}
                                    </p>
                                )}
                            </div>

                            <label className="flex items-center gap-2.5 text-sm text-muted">
                                <input
                                    type="checkbox"
                                    name="remember"
                                    checked={data.remember}
                                    onChange={(event) => setData('remember', event.target.checked)}
                                    className="size-4 rounded border-border accent-primary"
                                />
                                Remember this device
                            </label>

                            <Button type="submit" disabled={processing} className="w-full">
                                {processing ? 'Signing in…' : 'Sign in'}
                            </Button>
                        </form>

                        <p className="mt-6 text-xs leading-relaxed text-muted">
                            Trouble signing in? Contact{' '}
                            <a className="font-medium text-primary hover:underline" href={`mailto:${supportEmail}`}>
                                {supportEmail}
                            </a>
                            . Accounts are not self-service.
                        </p>

                        <Link
                            href="/"
                            className={buttonStyles('ghost', 'sm', 'mt-4 w-full text-muted')}
                        >
                            Continue without signing in
                        </Link>
                    </div>
                </div>
            </section>
        </PublicLayout>
    );
}
