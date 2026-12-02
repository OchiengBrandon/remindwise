import AuthLayoutTemplate from '@/layouts/auth/auth-simple-layout';
import { useTrans } from '@/lib/i18n';

export default function AuthLayout({
    title = '',
    description = '',
    children,
}: {
    title?: string;
    description?: string;
    children: React.ReactNode;
}) {
    const __ = useTrans();

    return (
        <AuthLayoutTemplate title={__(title)} description={__(description)}>
            {children}
        </AuthLayoutTemplate>
    );
}
