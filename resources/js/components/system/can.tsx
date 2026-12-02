import { useCan } from '@/lib/permissions';

/** Renders children only when the user holds the permission (the server still authorises). */
export function Can({
    permission,
    children,
    fallback = null,
}: {
    permission: string | string[];
    children: React.ReactNode;
    fallback?: React.ReactNode;
}) {
    const can = useCan();
    const list = Array.isArray(permission) ? permission : [permission];
    return <>{list.every(can) ? children : fallback}</>;
}
