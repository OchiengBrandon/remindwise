import { router } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';

export type UrlTab = {
    value: string;
    label: string;
    badge?: number | string;
    content: React.ReactNode;
};

/** Reads the active tab from `?tab=` (falls back to the first tab). */
export function activeTabFrom(search: string, tabs: { value: string }[]): string {
    const value = new URLSearchParams(search).get('tab');
    return tabs.some((t) => t.value === value) ? (value as string) : (tabs[0]?.value ?? '');
}

/** Tabs synced to `?tab=` (shareable, back-button friendly), with badges and overflow scroll. */
export function UrlTabs({ tabs, param = 'tab' }: { tabs: UrlTab[]; param?: string }) {
    const search =
        typeof window === 'undefined' ? '' : window.location.search.replace(`${param}=`, 'tab=');
    const active = activeTabFrom(search, tabs);

    const change = (value: string) => {
        const url = new URL(window.location.href);
        url.searchParams.set(param, value);
        router.visit(url.toString(), { preserveState: true, preserveScroll: true, replace: true });
    };

    return (
        <Tabs value={active} onValueChange={change}>
            <TabsList>
                {tabs.map((t) => (
                    <TabsTrigger key={t.value} value={t.value}>
                        {t.label}
                        {t.badge !== undefined && (
                            <Badge variant="secondary" className="ms-1 h-5 px-1.5 text-[10px]">
                                {t.badge}
                            </Badge>
                        )}
                    </TabsTrigger>
                ))}
            </TabsList>
            {tabs.map((t) => (
                <TabsContent key={t.value} value={t.value}>
                    {t.content}
                </TabsContent>
            ))}
        </Tabs>
    );
}
