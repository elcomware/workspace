import { ElcomwareLogo } from '@/components/v11/ElcomwareLogo';
import { useState } from 'react';
import {
    ArrowLeft,
    ArrowRight,
    Sun,
    Moon,
    Eye,
    EyeOff,
    LockKeyhole,
    Users,
    Building2,
} from 'lucide-react';
import './signin.css';

import { Head, useForm } from '@inertiajs/react';
import { useAppearance } from '@/hooks/use-appearance';
import PasskeyVerify from '@/components/passkey-verify';
export default function Login({
    client,
    demo,
    status,
    canRegister,
    canResetPassword,
}: {
    client: boolean;
    demo: { presets: Record<string, string>; password: string } | null;
    status?: string;
    canRegister: boolean;
    canResetPassword: boolean;
}) {
    const {
        data: { email, password, remember },
        setData,
        post,
        errors,
        clearErrors,
        processing: busy,
        reset,
    } = useForm({ email: '', password: '', remember: false });
    const [show, reveal] = useState(false);
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const dark = resolvedAppearance === 'dark';
    const error = errors.email || errors.password;
    return (
        <main className={'ew-signin ' + (client ? 'ew-client-login' : '')}>
            <Head title={client ? 'Client sign-in' : 'Team sign-in'} />
            <aside>
                <a href="/en/">
                    <ElcomwareLogo />
                </a>
                <section>
                    <div>{client ? 'Client portal' : 'Team workspace'}</div>
                    <p>
                        {client ? (
                            <>
                                Your project, from the first brief to{' '}
                                <em>handover.</em>
                            </>
                        ) : (
                            <>
                                Good work starts with a <em>shared plan.</em>
                            </>
                        )}
                    </p>
                    <span>
                        {client
                            ? 'Follow progress, review files and ask for support.'
                            : 'Plan the work, help your team and see what changes for clients.'}
                    </span>
                </section>
            </aside>
            <section className="ew-login-side">
                <header>
                    <a href="/en/">
                        <ArrowLeft size={16} /> Back to website
                    </a>
                    <button
                        type="button"
                        className="ws-theme"
                        aria-label={dark ? 'Use light mode' : 'Use dark mode'}
                        onClick={() =>
                            updateAppearance(dark ? 'light' : 'dark')
                        }
                    >
                        {dark ? <Sun size={18} /> : <Moon size={18} />}
                    </button>
                </header>
                <div className="signin-stack">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            post('/login', {
                                onFinish: () => reset('password'),
                            });
                        }}
                    >
                        {status && <p role="status">{status}</p>}
                        <div className="ew-login-kicker">
                            {client ? (
                                <Building2 size={18} />
                            ) : (
                                <Users size={18} />
                            )}{' '}
                            Elcomware {client ? 'Clients' : 'Workspace'}
                        </div>
                        <h1>{client ? 'Client sign-in' : 'Team sign-in'}</h1>
                        <p>
                            {client
                                ? 'Use the client account for your shared project.'
                                : 'Use a team account to open your workspace.'}
                        </p>
                        <label>
                            Email address
                            <input
                                required
                                autoComplete="username"
                                value={email}
                                type="email"
                                name="email"
                                id="email"
                                placeholder={
                                    client
                                        ? 'you@client.example'
                                        : 'you@team.example'
                                }
                                onChange={(e) => {
                                    setData('email', e.target.value);
                                    clearErrors();
                                }}
                            />
                        </label>
                        <label htmlFor="ew-password">Password</label>
                        <div className="ew-password">
                            <input
                                id="ew-password"
                                name="password"
                                type={show ? 'text' : 'password'}
                                required
                                autoComplete="current-password"
                                value={password}
                                placeholder="Enter password"
                                onChange={(e) => {
                                    setData('password', e.target.value);
                                    clearErrors();
                                }}
                            />
                            <button
                                type="button"
                                aria-label={
                                    show ? 'Hide password' : 'Show password'
                                }
                                onClick={() => reveal(!show)}
                            >
                                {show ? (
                                    <EyeOff size={18} />
                                ) : (
                                    <Eye size={18} />
                                )}
                            </button>
                        </div>
                        <div className="signin-controls">
                            <label>
                                <input
                                    type="checkbox"
                                    name="remember"
                                    checked={remember}
                                    onChange={(e) =>
                                        setData('remember', e.target.checked)
                                    }
                                />
                                Remember me
                            </label>
                            {canResetPassword && (
                                <a href="/forgot-password">Forgot password?</a>
                            )}
                        </div>
                        {error && (
                            <p className="ew-access-error" role="alert">
                                {error}
                            </p>
                        )}
                        <button
                            className="ew-enter"
                            type="submit"
                            disabled={busy || !email.trim() || !password}
                        >
                            {busy ? 'Signing in…' : 'Sign in'}
                            <ArrowRight size={17} />
                        </button>
                    </form>
                    <div className="signin-alternatives">
                        <div className="signin-passkey">
                            <PasskeyVerify label="Passkey" />
                        </div>
                        {canRegister && <a href="/register">Create account</a>}
                        <a href={client ? '/login' : '/portal'}>
                            {client ? 'Team sign-in' : 'Client sign-in'}
                        </a>
                    </div>
                    {demo && (
                        <div className="ew-examples">
                            <label>
                                Demo accounts
                                <select
                                    disabled={busy}
                                    value={
                                        Object.values(demo.presets).includes(
                                            email,
                                        ) && password === demo.password
                                            ? email
                                            : ''
                                    }
                                    onChange={(event) => {
                                        const value = event.target.value;
                                        setData({
                                            email: value,
                                            password: value
                                                ? demo.password
                                                : '',
                                            remember: false,
                                        });
                                        clearErrors();
                                    }}
                                >
                                    <option value="">
                                        Choose{' '}
                                        {client
                                            ? 'a client project'
                                            : 'a team member'}
                                    </option>
                                    {Object.entries(demo.presets).map(
                                        ([label, value]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                            </label>
                            <small>
                                <LockKeyhole size={14} />
                                Choose an account to fill both fields. Use
                                fictional details only.
                            </small>
                        </div>
                    )}
                </div>
            </section>
        </main>
    );
}
