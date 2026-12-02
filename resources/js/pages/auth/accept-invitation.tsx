import { Form, Head, Link } from '@inertiajs/react';
import { CircleAlert } from 'lucide-react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/lib/i18n';
import { accept } from '@/routes/invitations';
import { login } from '@/routes';

type Props = {
    token: string;
    invitation: {
        email: string;
        workspace: string;
        state: 'pending' | 'expired' | 'accepted' | 'revoked';
        expires_at: string;
        account_exists: boolean;
    } | null;
    signed_in_as: string | null;
};

export default function AcceptInvitation({ token, invitation, signed_in_as }: Props) {
    const __ = useTrans();

    if (invitation === null || invitation.state !== 'pending') {
        const message =
            invitation === null
                ? __('This invitation link is not valid.')
                : invitation.state === 'expired'
                  ? __(
                        'This invitation has expired. Ask the person who invited you to send a new one.',
                    )
                  : invitation.state === 'accepted'
                    ? __('This invitation has already been accepted.')
                    : __('This invitation was withdrawn.');

        return (
            <>
                <Head title={__('Invitation')} />
                <div className="flex flex-col items-center gap-3 text-center" role="alert">
                    <CircleAlert className="size-8 text-muted-foreground" aria-hidden />
                    <p className="text-sm">{message}</p>
                    <Button variant="outline" asChild>
                        <Link href={login()}>{__('Go to sign in')}</Link>
                    </Button>
                </div>
            </>
        );
    }

    const mismatch =
        signed_in_as !== null && signed_in_as.toLowerCase() !== invitation.email.toLowerCase();
    const needsAccount = signed_in_as === null && !invitation.account_exists;

    return (
        <>
            <Head title={__('Join :workspace', { workspace: invitation.workspace })} />
            <div className="mb-4 text-center">
                <h1 className="text-lg font-semibold">
                    {__('Join :workspace', { workspace: invitation.workspace })}
                </h1>
                <p className="text-sm text-muted-foreground">
                    {__('Invitation for :email', { email: invitation.email })}
                </p>
            </div>

            {mismatch ? (
                <p className="rounded-md border p-3 text-sm" role="alert">
                    {__(
                        'You are signed in as :current. Sign out and sign in as :email to accept.',
                        { current: signed_in_as, email: invitation.email },
                    )}
                </p>
            ) : (
                <Form
                    {...accept.form(token)}
                    resetOnError={['password', 'password_confirmation']}
                    className="flex flex-col gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            {needsAccount && (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="name">{__('Your name')}</Label>
                                        <Input
                                            id="name"
                                            name="name"
                                            required
                                            autoComplete="name"
                                            autoFocus
                                        />
                                        <InputError message={errors.name} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="password">{__('Choose a password')}</Label>
                                        <PasswordInput
                                            id="password"
                                            name="password"
                                            required
                                            autoComplete="new-password"
                                        />
                                        <InputError message={errors.password} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="password_confirmation">
                                            {__('Confirm password')}
                                        </Label>
                                        <PasswordInput
                                            id="password_confirmation"
                                            name="password_confirmation"
                                            required
                                            autoComplete="new-password"
                                        />
                                    </div>
                                </>
                            )}
                            {!needsAccount && signed_in_as === null && (
                                <p className="text-sm text-muted-foreground">
                                    {__('You already have an account. Sign in first, then accept.')}
                                </p>
                            )}
                            <InputError message={errors.invitation} />
                            <Button type="submit" disabled={processing}>
                                {processing && <Spinner />}
                                {needsAccount
                                    ? __('Create account and join')
                                    : signed_in_as
                                      ? __('Accept invitation')
                                      : __('Sign in to accept')}
                            </Button>
                        </>
                    )}
                </Form>
            )}
        </>
    );
}
