import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/lib/i18n';
import { store } from '@/routes/platform/login';

export default function PlatformLogin() {
    const __ = useTrans();

    return (
        <>
            <Head title={__('Platform sign in')} />
            <Form {...store.form()} resetOnError={['password']} className="flex flex-col gap-5">
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="email">{__('Email')}</Label>
                            <Input
                                id="email"
                                name="email"
                                type="email"
                                required
                                autoFocus
                                autoComplete="username"
                            />
                            <InputError message={errors.email} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="password">{__('Password')}</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                autoComplete="current-password"
                            />
                            <InputError message={errors.password} />
                        </div>
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            {__('Sign in')}
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

PlatformLogin.layout = {
    title: 'Platform operators',
    description: 'Sign in to manage workspaces, plans and the platform.',
};
