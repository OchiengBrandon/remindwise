import { Form, Head } from '@inertiajs/react';
import { REGEXP_ONLY_DIGITS } from 'input-otp';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { InputOTP, InputOTPGroup, InputOTPSlot } from '@/components/ui/input-otp';
import { useTrans } from '@/lib/i18n';
import { verify } from '@/routes/platform/two-factor';

export default function PlatformTwoFactor() {
    const __ = useTrans();
    const [recovery, setRecovery] = useState(false);
    const [code, setCode] = useState('');

    return (
        <>
            <Head title={__('Two-factor authentication')} />
            <Form {...verify.form()} resetOnError className="space-y-4">
                {({ errors, processing, clearErrors }) => (
                    <>
                        {recovery ? (
                            <div className="grid gap-2">
                                <Input
                                    name="recovery_code"
                                    placeholder={__('Recovery code')}
                                    autoFocus
                                    required
                                    autoComplete="one-time-code"
                                />
                            </div>
                        ) : (
                            <div className="flex flex-col items-center gap-2">
                                <InputOTP
                                    name="code"
                                    maxLength={6}
                                    value={code}
                                    onChange={setCode}
                                    pattern={REGEXP_ONLY_DIGITS}
                                    autoFocus
                                >
                                    <InputOTPGroup>
                                        {Array.from({ length: 6 }, (_, i) => (
                                            <InputOTPSlot key={i} index={i} />
                                        ))}
                                    </InputOTPGroup>
                                </InputOTP>
                            </div>
                        )}
                        <InputError message={errors.code ?? errors.recovery_code} />
                        <Button type="submit" className="w-full" disabled={processing}>
                            {__('Continue')}
                        </Button>
                        <button
                            type="button"
                            className="w-full text-center text-sm text-muted-foreground underline underline-offset-4"
                            onClick={() => {
                                setRecovery(!recovery);
                                setCode('');
                                clearErrors();
                            }}
                        >
                            {recovery
                                ? __('Use an authentication code')
                                : __('Use a recovery code')}
                        </button>
                    </>
                )}
            </Form>
        </>
    );
}

PlatformTwoFactor.layout = {
    title: 'Two-factor authentication',
    description: 'Enter the code from your authenticator app.',
};
