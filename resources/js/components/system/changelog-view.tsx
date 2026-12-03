import { Head } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import { PageHeader } from '@/components/layout/page-header';
import { useTrans } from '@/lib/i18n';

/** Release notes rendered from CHANGELOG.md (server-side Markdown, raw HTML stripped). */
export function ChangelogView({ html }: { html: string }) {
    const __ = useTrans();

    return (
        <>
            <Head title={__("What's new")} />
            <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={
                        <span className="flex items-center gap-2">
                            <Sparkles className="size-5 text-primary" />
                            {__("What's new")}
                        </span>
                    }
                    description={__('Changes and improvements in each release.')}
                />
                <article
                    className="changelog rounded-3xl border border-border/70 bg-card p-5 shadow-xs md:p-8 dark:border-transparent"
                    dangerouslySetInnerHTML={{ __html: html }}
                />
            </div>
        </>
    );
}
