import { Form, Head } from '@inertiajs/react';
import { useRef } from 'react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
/* @chisel-passkeys */
import type { Props as ManagePasskeysProps } from '@/components/manage-passkeys';
import ManagePasskeys from '@/components/manage-passkeys';
/* @end-chisel-passkeys */
/* @chisel-2fa */
import type { Props as ManageTwoFactorProps } from '@/components/manage-two-factor';
import ManageTwoFactor from '@/components/manage-two-factor';
/* @end-chisel-2fa */

// oxfmt-ignore
type Props = {
    passwordRules: string;
} /* @chisel-passkeys */ & ManagePasskeysProps /* @end-chisel-passkeys */ /* @chisel-2fa */ &
    ManageTwoFactorProps; /* @end-chisel-2fa */

export default function Security(props: Props) {
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);

    return (
        <>
            <Head title="Security settings" />

            <div>
                <h2>Security</h2>
                <p>
                    Update your password, manage two-factor authentication, and
                    configure passkeys.
                </p>
            </div>

            <nav className="account-jumps" aria-label="Security options">
                <a href="#password-settings">Password</a>
                {props.canManageTwoFactor && (
                    <a href="#two-factor-settings">
                        Two-factor · {props.twoFactorEnabled ? 'On' : 'Off'}
                    </a>
                )}
                {props.canManagePasskeys && (
                    <a href="#passkey-settings">
                        Passkeys · {props.passkeys?.length ?? 0}
                    </a>
                )}
            </nav>
            <Form
                id="password-settings"
                {...SecurityController.update.form()}
                options={{ preserveScroll: true }}
                resetOnError={[
                    'password',
                    'password_confirmation',
                    'current_password',
                ]}
                resetOnSuccess
                onError={(errors) => {
                    if (errors.password) {
                        passwordInput.current?.focus();
                    }
                    if (errors.current_password) {
                        currentPasswordInput.current?.focus();
                    }
                }}
            >
                {({ errors, processing }) => (
                    <>
                        <div className="ac-fields password-fields">
                            <label htmlFor="current_password">
                                Current password
                                <PasswordInput
                                    id="current_password"
                                    ref={currentPasswordInput}
                                    name="current_password"
                                    autoComplete="current-password"
                                    placeholder="Current password"
                                />
                                <InputError message={errors.current_password} />
                            </label>

                            <label htmlFor="password">
                                New password
                                <PasswordInput
                                    id="password"
                                    ref={passwordInput}
                                    name="password"
                                    autoComplete="new-password"
                                    placeholder="New password"
                                    passwordrules={props.passwordRules}
                                />
                                <InputError message={errors.password} />
                            </label>

                            <label htmlFor="password_confirmation">
                                Confirm password
                                <PasswordInput
                                    id="password_confirmation"
                                    name="password_confirmation"
                                    autoComplete="new-password"
                                    placeholder="Confirm password"
                                    passwordrules={props.passwordRules}
                                />
                                <InputError
                                    message={errors.password_confirmation}
                                />
                            </label>
                        </div>

                        <footer>
                            <button
                                className="primary"
                                type="submit"
                                disabled={processing}
                                data-test="update-password-button"
                            >
                                {processing ? 'Saving…' : 'Update password'}
                            </button>
                        </footer>
                    </>
                )}
            </Form>

            {/* @chisel-2fa */}
            <div id="two-factor-settings" className="ac-note">
                <ManageTwoFactor
                    canManageTwoFactor={props.canManageTwoFactor}
                    requiresConfirmation={props.requiresConfirmation}
                    twoFactorEnabled={props.twoFactorEnabled}
                />
            </div>
            {/* @end-chisel-2fa */}

            {/* @chisel-passkeys */}
            <div id="passkey-settings" className="ac-note">
                <ManagePasskeys
                    canManagePasskeys={props.canManagePasskeys}
                    passkeys={props.passkeys}
                />
            </div>
            {/* @end-chisel-passkeys */}
        </>
    );
}
