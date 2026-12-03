import { Form, Head, Link } from '@inertiajs/react';
import { Building2, LogOut } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/lib/i18n';
import { logout } from '@/routes';
import { switchMethod } from '@/routes/workspaces';

type Workspace = {
    id: string;
    slug: string;
    name: string;
    status: string;
    is_last: boolean;
};

export default function Workspaces({ workspaces }: { workspaces: Workspace[] }) {
    const __ = useTrans();

    return (
        <>
            <Head title={__('Choose a workspace')} />

            {workspaces.length === 0 ? (
                <div className="flex flex-col items-center gap-4 text-center" role="status">
                    <div className="flex size-12 items-center justify-center rounded-full bg-muted">
                        <Building2 className="size-6 text-muted-foreground" aria-hidden />
                    </div>
                    <div className="space-y-1">
                        <h2 className="font-medium">{__('No workspaces yet')}</h2>
                        <p className="text-sm text-muted-foreground">
                            {__(
                                'You are not a member of any active workspace. Ask an administrator to invite you, or sign out and use another account.',
                            )}
                        </p>
                    </div>
                    <Button variant="outline" asChild>
                        <Link href={logout()} as="button">
                            <LogOut className="size-4" aria-hidden />
                            {__('Sign out')}
                        </Link>
                    </Button>
                </div>
            ) : (
                <ul className="flex flex-col gap-2" aria-label={__('Workspaces')}>
                    {workspaces.map((workspace) => (
                        <li key={workspace.id}>
                            <Form {...switchMethod.form(workspace.slug)}>
                                {({ processing }) => (
                                    <button
                                        type="submit"
                                        disabled={processing}
                                        className="flex min-h-11 w-full items-center gap-3 rounded-2xl border p-3 text-start transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-60"
                                    >
                                        <span className="flex size-9 shrink-0 items-center justify-center rounded-md bg-primary/10 text-sm font-semibold text-primary">
                                            {workspace.name.slice(0, 2).toUpperCase()}
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span
                                                className="block truncate font-medium"
                                                title={workspace.name}
                                            >
                                                {workspace.name}
                                            </span>
                                            <span className="block truncate text-xs text-muted-foreground">
                                                {workspace.slug}
                                            </span>
                                        </span>
                                        {workspace.is_last && (
                                            <Badge variant="secondary">{__('Last used')}</Badge>
                                        )}
                                        {processing ? (
                                            <Spinner aria-label={__('Opening…')} />
                                        ) : (
                                            <span className="text-sm text-muted-foreground">
                                                {__('Open')}
                                            </span>
                                        )}
                                    </button>
                                )}
                            </Form>
                        </li>
                    ))}
                </ul>
            )}
        </>
    );
}

Workspaces.layout = {
    title: 'Choose a workspace',
    description:
        'Select the business you want to work in. You can switch at any time from the sidebar.',
};
