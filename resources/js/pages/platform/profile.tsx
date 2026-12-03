import { Form, Head, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTrans } from '@/lib/i18n';
import { password } from '@/routes/platform/profile';
import { confirm, disable, enable, recoveryCodes } from '@/routes/platform/profile/two-factor';

type Props = {
    two_factor: {
        enabled: boolean;
        pending: boolean;
        qr_svg: string | null;
        secret: string | null;
        recovery_codes: string[];
    };
};

export default function PlatformProfile({ two_factor }: Props) {
    const __ = useTrans();

    return (
        <>
            <Head title={__('Your platform account')} />
            <div className="grid max-w-2xl gap-10">
                <section className="space-y-4">
                    <Heading variant="small" title={__('Change password')} />
                    <Form
                        {...password.form()}
                        resetOnSuccess
                        options={{ preserveScroll: true }}
                        className="grid gap-4"
                    >
                        {({ errors, processing }) => (
                            <>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="current_password">
                                        {__('Current password')}
                                    </Label>
                                    <PasswordInput
                                        id="current_password"
                                        name="current_password"
                                        autoComplete="current-password"
                                    />
                                    <InputError message={errors.current_password} />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="password">{__('New password')}</Label>
                                    <PasswordInput
                                        id="password"
                                        name="password"
                                        autoComplete="new-password"
                                    />
                                    <InputError message={errors.password} />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="password_confirmation">
                                        {__('Confirm password')}
                                    </Label>
                                    <PasswordInput
                                        id="password_confirmation"
                                        name="password_confirmation"
                                        autoComplete="new-password"
                                    />
                                </div>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    className="justify-self-start"
                                >
                                    {__('Save')}
                                </Button>
                            </>
                        )}
                    </Form>
                </section>

                <section className="space-y-4">
                    <div className="flex items-center gap-2">
                        <Heading variant="small" title={__('Two-factor authentication')} />
                        <Badge variant={two_factor.enabled ? 'default' : 'outline'}>
                            {two_factor.enabled ? __('On') : __('Off')}
                        </Badge>
                    </div>
                    {!two_factor.enabled && !two_factor.pending && (
                        <Button
                            onClick={() => router.post(enable.url(), {}, { preserveScroll: true })}
                        >
                            {__('Enable two-factor authentication')}
                        </Button>
                    )}
                    {two_factor.pending && (
                        <div className="grid gap-4 rounded-3xl border border-border/70 bg-card p-4 dark:border-transparent">
                            <p className="text-sm">
                                {__(
                                    'Scan this QR code with your authenticator app, then enter the 6-digit code.',
                                )}
                            </p>
                            {two_factor.qr_svg && (
                                <div
                                    className="size-48 rounded bg-white p-2"
                                    dangerouslySetInnerHTML={{ __html: two_factor.qr_svg }}
                                />
                            )}
                            {two_factor.secret && (
                                <p className="font-mono text-xs break-all">{two_factor.secret}</p>
                            )}
                            <Form
                                {...confirm.form()}
                                options={{ preserveScroll: true }}
                                className="flex flex-wrap items-start gap-2"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <div className="grid gap-1">
                                            <Input
                                                name="code"
                                                inputMode="numeric"
                                                autoComplete="one-time-code"
                                                placeholder="123456"
                                                aria-label={__('Authentication code')}
                                            />
                                            <InputError message={errors.code} />
                                        </div>
                                        <Button type="submit" disabled={processing}>
                                            {__('Confirm')}
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </div>
                    )}
                    {two_factor.enabled && (
                        <div className="grid gap-4">
                            <div>
                                <p className="mb-2 text-sm">
                                    {__(
                                        'Store these recovery codes somewhere safe. Each can be used once.',
                                    )}
                                </p>
                                <ul className="grid grid-cols-2 gap-1 rounded-md border bg-muted/40 p-3 font-mono text-xs">
                                    {two_factor.recovery_codes.map((code) => (
                                        <li key={code}>{code}</li>
                                    ))}
                                </ul>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    className="mt-2"
                                    onClick={() =>
                                        router.post(
                                            recoveryCodes.url(),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    {__('Regenerate recovery codes')}
                                </Button>
                            </div>
                            <Form
                                {...disable.form()}
                                options={{ preserveScroll: true }}
                                className="flex flex-wrap items-start gap-2"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <div className="grid gap-1">
                                            <PasswordInput
                                                name="current_password"
                                                placeholder={__('Current password')}
                                                autoComplete="current-password"
                                            />
                                            <InputError message={errors.current_password} />
                                        </div>
                                        <Button
                                            type="submit"
                                            variant="destructive"
                                            disabled={processing}
                                        >
                                            {__('Disable')}
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}
