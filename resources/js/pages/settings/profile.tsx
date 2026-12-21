import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Trash2, Upload } from 'lucide-react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/delete-user';
import InputError from '@/components/input-error';
import { destroy, store } from '@/routes/avatar';
import { send } from '@/routes/verification';
import type { Auth } from '@/types';

type AccountProps = {
    name: string;
    email: string;
    avatar: string | null;
    role: string;
    organization: string;
    location: string;
    phone: string;
    bio: string;
};

type PageProps = {
    auth: Auth;
    account?: AccountProps;
    mustVerifyEmail: boolean;
    status?: string;
};

export default function Profile({ mustVerifyEmail, status }: PageProps) {
    const { auth, account } = usePage<PageProps>().props;
    const avatar =
        account?.avatar ??
        (auth.user?.avatar ? String(auth.user.avatar) : null);

    const [file, choose] = useState<File>();
    const [preview, show] = useState<string>();
    const [problem, report] = useState('');
    const [uploading, setUploading] = useState(false);
    useEffect(() => {
        if (!file) {
            show(undefined);
            return;
        }
        const url = URL.createObjectURL(file);
        show(url);
        return () => URL.revokeObjectURL(url);
    }, [file]);
    function savePhoto() {
        if (!file || uploading) return;
        router.post(
            store.url(),
            { photo: file },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => setUploading(true),
                onError: (errors) =>
                    report(errors.photo ?? 'Photo could not be saved.'),
                onSuccess: () => {
                    choose(undefined);
                    report('');
                },
                onFinish: () => setUploading(false),
            },
        );
    }
    return (
        <>
            <Head title="Profile settings" />

            <div>
                <h2>Profile</h2>
                <p>
                    Update your contact details, bio, and profile photo used
                    across the workspace.
                </p>
            </div>

            <div className="account-portrait">
                {preview && (
                    <span className="ac-avatar">
                        <img
                            src={preview}
                            alt="New profile photo preview"
                            onError={() => {
                                choose(undefined);
                                report(
                                    'Choose a readable JPEG, PNG or WebP image.',
                                );
                            }}
                        />
                    </span>
                )}
                <div>
                    <strong>Profile picture</strong>
                    <p>JPEG, PNG or WebP · Up to 2 MB · 4096 × 4096 pixels</p>
                    <div className="ac-photo">
                        <label>
                            <Upload size={16} />
                            {avatar || preview
                                ? 'Change photo'
                                : 'Choose photo'}
                            <input
                                type="file"
                                name="photo"
                                disabled={uploading}
                                accept="image/jpeg,image/png,image/webp"
                                onChange={(e) => {
                                    const selected = e.target.files?.[0];
                                    e.target.value = '';
                                    if (!selected) return;
                                    const error =
                                        selected.size > 2097152
                                            ? 'Choose an image smaller than 2 MB.'
                                            : ![
                                                    'image/jpeg',
                                                    'image/png',
                                                    'image/webp',
                                                ].includes(selected.type)
                                              ? 'Choose a JPEG, PNG or WebP image.'
                                              : '';
                                    report(error);
                                    choose(error ? undefined : selected);
                                }}
                            />
                        </label>
                        {file ? (
                            <>
                                <button
                                    className="primary"
                                    disabled={uploading}
                                    onClick={savePhoto}
                                >
                                    {uploading ? 'Saving…' : 'Save photo'}
                                </button>
                                <button
                                    disabled={uploading}
                                    onClick={() => {
                                        choose(undefined);
                                        report('');
                                    }}
                                >
                                    Cancel
                                </button>
                            </>
                        ) : (
                            avatar && (
                                <Form
                                    {...destroy.form()}
                                    options={{ preserveScroll: true }}
                                >
                                    {({ processing }) => (
                                        <button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            <Trash2 size={15} />
                                            Remove photo
                                        </button>
                                    )}
                                </Form>
                            )
                        )}
                    </div>
                    {problem && (
                        <p className="ac-error" role="alert">
                            {problem}
                        </p>
                    )}
                </div>
            </div>
            <Form
                {...ProfileController.update.form()}
                options={{ preserveScroll: true }}
            >
                {({ processing, errors }) => (
                    <>
                        <div className="ac-fields">
                            <label htmlFor="name">
                                Full name
                                <input
                                    id="name"
                                    name="name"
                                    defaultValue={
                                        account?.name ?? auth.user.name
                                    }
                                    required
                                    autoComplete="name"
                                    placeholder="Full name"
                                />
                                <InputError message={errors.name} />
                            </label>

                            <label htmlFor="email">
                                Email address
                                <input
                                    id="email"
                                    type="email"
                                    name="email"
                                    defaultValue={
                                        account?.email ?? auth.user.email
                                    }
                                    required
                                    autoComplete="username"
                                    placeholder="Email address"
                                />
                                <InputError message={errors.email} />
                            </label>

                            <label htmlFor="location">
                                Location
                                <input
                                    id="location"
                                    name="location"
                                    defaultValue={account?.location ?? ''}
                                    maxLength={120}
                                    placeholder="Lomé, Togo"
                                />
                                <InputError message={errors.location} />
                            </label>

                            <label htmlFor="phone">
                                Phone
                                <input
                                    id="phone"
                                    name="phone"
                                    defaultValue={account?.phone ?? ''}
                                    maxLength={40}
                                    placeholder="+228 90 00 00 00"
                                />
                                <InputError message={errors.phone} />
                            </label>
                        </div>

                        <label htmlFor="bio">
                            Bio
                            <textarea
                                id="bio"
                                name="bio"
                                rows={3}
                                maxLength={1000}
                                defaultValue={account?.bio ?? ''}
                                placeholder="Short note about your role and focus"
                            />
                            <InputError message={errors.bio} />
                        </label>

                        {/* @chisel-email-verification */}
                        {mustVerifyEmail &&
                            auth.user.email_verified_at === null && (
                                <div className="ac-note">
                                    <p>
                                        Your email address is unverified.{' '}
                                        <Link href={send()} as="button">
                                            Re-send verification email
                                        </Link>
                                    </p>
                                    {status === 'verification-link-sent' && (
                                        <p role="status">
                                            A new verification link has been
                                            sent to your email address.
                                        </p>
                                    )}
                                </div>
                            )}
                        {/* @end-chisel-email-verification */}

                        <footer>
                            <button
                                className="primary"
                                type="submit"
                                disabled={processing}
                                data-test="update-profile-button"
                            >
                                {processing ? 'Saving…' : 'Save profile'}
                            </button>
                        </footer>
                    </>
                )}
            </Form>

            <details className="ac-note account-delete">
                <summary>Delete account</summary>
                <DeleteUser />
            </details>
        </>
    );
}
