import { router, usePage } from '@inertiajs/react';
import { UserRoundCog } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { formatLastActive } from '@/components/browser-sessions';
import { useTrans } from '@/lib/i18n';
import { stop } from '@/routes/platform/impersonation';

/** Persistent red banner while a platform operator acts as a tenant user (spec 01 §5). */
export function ImpersonationBanner() {
    const __ = useTrans();
    const { impersonation, locale } = usePage().props;

    if (!impersonation) {
        return null;
    }

    return (
        <>
            {/* Spacer so the fixed banner never covers page content. */}
            <div aria-hidden className="h-12" />
            <div
                role="alert"
                className="fixed inset-x-0 bottom-0 z-50 flex flex-wrap items-center justify-center gap-x-3 gap-y-1 bg-red-600 px-4 py-2 text-sm text-white shadow-lg"
            >
                <UserRoundCog className="size-4" aria-hidden />
                <span>
                    {__(':operator is signed in as :user', {
                        operator: impersonation.operator ?? '',
                        user: impersonation.user ?? '',
                    })}
                    {' · '}
                    {__('ends :when', { when: formatLastActive(impersonation.expires_at, locale) })}
                </span>
                <Button
                    size="sm"
                    variant="secondary"
                    className="h-7"
                    onClick={() => router.post(stop.url())}
                >
                    {__('Stop impersonating')}
                </Button>
            </div>
        </>
    );
}
