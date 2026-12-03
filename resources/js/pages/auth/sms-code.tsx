import { Form, Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { REGEXP_ONLY_DIGITS } from 'input-otp';
import { useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { InputOTP, InputOTPGroup, InputOTPSlot } from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/lib/i18n';
import { logout } from '@/routes';
import smsCode from '@/routes/sms-code';

type Props = {
    needs_phone: boolean;
    can_change_phone: boolean;
    phone: string | null;
    resend_in: number;
    length: number;
    trust_days: number;
};

function useCountdown(seconds: number): number {
    const [left, setLeft] = useState(seconds);
    useEffect(() => setLeft(seconds), [seconds]);
    useEffect(() => {
        if (left <= 0) return;
        const timer = window.setTimeout(() => setLeft((s) => s - 1), 1000);
        return () => window.clearTimeout(timer);
    }, [left]);
    return left;
}

/** Second sign-in step: add a mobile number if the account has none, then type the SMS code. */
export default function SmsCode({
    needs_phone,
    can_change_phone,
    phone,
    resend_in,
    length,
    trust_days,
}: Props) {
    const __ = useTrans();
    const [code, setCode] = useState('');
    const wait = useCountdown(resend_in);

    setLayoutProps({
        title: needs_phone ? __('Add your mobile number') : __('Check your phone'),
        description: needs_phone
            ? __('We send a sign-in code to this number by SMS each time you sign in.')
            : __('Enter the code we sent by SMS to :phone.', { phone: phone ?? '' }),
    });

    const signOut = (
        <Link
            href={logout()}
            as="button"
            className="text-sm text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
        >
            {__('Sign out')}
        </Link>
    );

    if (needs_phone) {
        return (
            <>
                <Head title={__('Add your mobile number')} />
                <Form {...smsCode.phone.form()} className="space-y-5">
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="phone">{__('Mobile number')}</Label>
                                <Input
                                    id="phone"
                                    name="phone"
                                    type="tel"
                                    inputMode="tel"
                                    autoComplete="tel"
                                    placeholder="07XX XXX XXX"
                                    required
                                    autoFocus
                                />
                                <InputError message={errors.phone} />
                            </div>
                            <Button type="submit" className="w-full" disabled={processing}>
                                {processing && <Spinner />}
                                {__('Send code')}
                            </Button>
                        </>
                    )}
                </Form>
                <div className="text-center">{signOut}</div>
            </>
        );
    }

    return (
        <>
            <Head title={__('Check your phone')} />
            <Form {...smsCode.verify.form()} className="space-y-5" resetOnError>
                {({ errors, processing }) => (
                    <>
                        <div className="flex flex-col items-center gap-3">
                            <InputOTP
                                name="code"
                                maxLength={length}
                                value={code}
                                onChange={setCode}
                                disabled={processing}
                                pattern={REGEXP_ONLY_DIGITS}
                                autoComplete="one-time-code"
                                autoFocus
                            >
                                <InputOTPGroup>
                                    {Array.from({ length }, (_, index) => (
                                        <InputOTPSlot key={index} index={index} />
                                    ))}
                                </InputOTPGroup>
                            </InputOTP>
                            <InputError message={errors.code} />
                        </div>
                        {trust_days > 0 && (
                            <label className="flex items-start gap-3 rounded-2xl border p-3 text-sm">
                                <Checkbox name="trust" value="1" className="mt-0.5" />
                                <span>
                                    <span className="font-medium">
                                        {__('Trust this browser for :days days', {
                                            days: trust_days,
                                        })}
                                    </span>
                                    <span className="block text-muted-foreground">
                                        {__(
                                            'Only on your own device. Leave unticked on shared or public computers.',
                                        )}
                                    </span>
                                </span>
                            </label>
                        )}
                        <Button
                            type="submit"
                            className="w-full"
                            disabled={processing || code.length < length}
                        >
                            {processing && <Spinner />}
                            {__('Continue')}
                        </Button>
                    </>
                )}
            </Form>

            <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                <Form {...smsCode.resend.form()}>
                    {({ errors, processing }) => (
                        <>
                            <button
                                type="submit"
                                disabled={processing || wait > 0}
                                className="text-primary underline-offset-4 hover:underline disabled:text-muted-foreground disabled:no-underline"
                            >
                                {wait > 0
                                    ? __('Send a new code in :seconds s', { seconds: String(wait) })
                                    : __('Send a new code')}
                            </button>
                            <InputError message={errors.code} />
                        </>
                    )}
                </Form>
                {can_change_phone ? (
                    <button
                        type="button"
                        onClick={() => router.delete(smsCode.phone.change.url())}
                        className="text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
                    >
                        {__('Use a different number')}
                    </button>
                ) : (
                    signOut
                )}
            </div>
        </>
    );
}
