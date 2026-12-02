import { Link, usePage } from '@inertiajs/react';
import {
    BellRing,
    CheckCheck,
    MailCheck,
    MessageSquareText,
    Moon,
    Sun,
    Workflow,
} from 'lucide-react';
import { BrandMark } from '@/components/brand-mark';
import { useAppearance } from '@/hooks/use-appearance';
import { useTrans } from '@/lib/i18n';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

const highlights = [
    {
        icon: MessageSquareText,
        title: 'SMS and email reminders',
        text: 'Reach every customer on the channel they prefer.',
    },
    {
        icon: Workflow,
        title: 'Automations that run themselves',
        text: 'Follow-ups, recalls and confirmations on schedule.',
    },
    {
        icon: CheckCheck,
        title: 'Delivery you can see',
        text: 'Track every message from queued to delivered.',
    },
] as const;

const activity = [
    { icon: BellRing, label: 'Reminder scheduled', tone: 'bg-amber-400/20 text-amber-200' },
    { icon: MailCheck, label: 'Delivered', tone: 'bg-sky-400/20 text-sky-200' },
    { icon: CheckCheck, label: 'Confirmed by reply', tone: 'bg-emerald-400/20 text-emerald-200' },
] as const;

/** Sign-in shell: brand panel (large screens) beside the form; product name and logo come from platform settings. */
export default function AuthSimpleLayout({ children, title, description }: AuthLayoutProps) {
    const __ = useTrans();
    const { name, brand } = usePage().props;
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const dark = resolvedAppearance === 'dark';

    return (
        <div className="grid min-h-svh bg-background lg:grid-cols-[1.05fr_1fr]">
            <aside className="relative hidden overflow-hidden bg-zinc-950 p-10 text-white lg:flex lg:flex-col">
                <div className="pointer-events-none absolute -top-32 -left-24 size-[28rem] rounded-full bg-primary/40 blur-3xl" />
                <div className="pointer-events-none absolute -right-24 bottom-0 size-[24rem] rounded-full bg-violet-500/25 blur-3xl" />
                <div
                    className="pointer-events-none absolute inset-0 opacity-[0.07]"
                    style={{
                        backgroundImage:
                            'linear-gradient(to right, white 1px, transparent 1px), linear-gradient(to bottom, white 1px, transparent 1px)',
                        backgroundSize: '44px 44px',
                    }}
                />

                <Link
                    href={home()}
                    className="relative z-10 flex items-center gap-3 text-lg font-semibold"
                >
                    <BrandMark />
                    {name}
                </Link>

                <div className="relative z-10 my-auto max-w-md space-y-10 py-12">
                    <div className="animate-in space-y-4 duration-500 fill-mode-both fade-in slide-in-from-bottom-3">
                        <h2 className="text-4xl leading-tight font-semibold tracking-tight text-balance">
                            {__('Every appointment remembered. Every customer back on time.')}
                        </h2>
                        <p className="text-base text-white/65">
                            {__(
                                'Messaging, reminders and automations for businesses that run on bookings.',
                            )}
                        </p>
                    </div>

                    <ul className="space-y-5">
                        {highlights.map(({ icon: Icon, title: heading, text }, i) => (
                            <li
                                key={heading}
                                style={{ animationDelay: `${150 + i * 100}ms` }}
                                className="flex animate-in gap-4 duration-400 fill-mode-both fade-in slide-in-from-left-3"
                            >
                                <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-white/10 ring-1 ring-white/15">
                                    <Icon className="size-5" />
                                </span>
                                <div>
                                    <p className="font-medium">{__(heading)}</p>
                                    <p className="text-sm text-white/60">{__(text)}</p>
                                </div>
                            </li>
                        ))}
                    </ul>

                    <div
                        className="animate-in rounded-2xl border border-white/10 bg-white/5 p-4 backdrop-blur delay-500 duration-500 fill-mode-both fade-in slide-in-from-bottom-4"
                        aria-hidden="true"
                    >
                        <div className="space-y-2.5">
                            {activity.map(({ icon: Icon, label, tone }) => (
                                <div
                                    key={label}
                                    className="flex items-center gap-3 rounded-xl bg-white/5 px-3 py-2.5"
                                >
                                    <span
                                        className={`flex size-8 items-center justify-center rounded-lg ${tone}`}
                                    >
                                        <Icon className="size-4" />
                                    </span>
                                    <span className="text-sm text-white/80">{__(label)}</span>
                                    <span className="ml-auto size-2 rounded-full bg-emerald-400 shadow-[0_0_10px] shadow-emerald-400" />
                                </div>
                            ))}
                        </div>
                    </div>
                </div>

                <p className="relative z-10 text-xs text-white/45">
                    © {new Date().getFullYear()} {name}
                    {brand?.support_email && (
                        <>
                            {' · '}
                            <a
                                href={`mailto:${brand.support_email}`}
                                className="hover:text-white/80"
                            >
                                {brand.support_email}
                            </a>
                        </>
                    )}
                </p>
            </aside>

            <main className="relative flex flex-col px-4 py-6 sm:px-8">
                <div className="flex items-center justify-between">
                    <Link
                        href={home()}
                        className="flex items-center gap-2.5 font-semibold lg:invisible"
                    >
                        <BrandMark className="size-8" />
                        {name}
                    </Link>
                    <button
                        type="button"
                        onClick={() => updateAppearance(dark ? 'light' : 'dark')}
                        className="inline-flex size-9 items-center justify-center rounded-full text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        aria-label={dark ? __('Light mode') : __('Dark mode')}
                    >
                        {dark ? <Sun className="size-4" /> : <Moon className="size-4" />}
                    </button>
                </div>

                <div className="mx-auto flex w-full max-w-[400px] flex-1 animate-in flex-col justify-center gap-8 py-10 duration-300 fill-mode-both fade-in slide-in-from-bottom-2">
                    <div className="space-y-2">
                        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
                            {title}
                        </h1>
                        {description && (
                            <p className="text-sm text-muted-foreground">{description}</p>
                        )}
                    </div>
                    {children}
                </div>
            </main>
        </div>
    );
}
