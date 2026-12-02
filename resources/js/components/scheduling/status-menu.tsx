import { router } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useTrans } from '@/lib/i18n';
import { status as statusRoute } from '@/routes/appointments';
import type { AppointmentRow, SchedulingOptions } from './types';

/** Change status; cancelling asks for a reason from settings. */
export function StatusMenu({
    appointment,
    options,
}: {
    appointment: AppointmentRow;
    options: SchedulingOptions;
}) {
    const __ = useTrans();
    const current = options.statuses.find((s) => s.key === appointment.status);
    const set = (status: string, reason?: string) =>
        router.put(
            statusRoute.url({ appointment: appointment.id }),
            { status, reason: reason ?? null },
            { preserveScroll: true },
        );

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    size="sm"
                    variant="outline"
                    className="h-7 gap-1 px-2 text-xs"
                    style={{ borderColor: current?.color, color: current?.color }}
                >
                    {__(current?.label ?? appointment.status)}
                    <ChevronDown className="size-3" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <DropdownMenuLabel>{__('Set status')}</DropdownMenuLabel>
                {options.statuses
                    .filter((s) => s.stage !== 'cancelled' && s.key !== appointment.status)
                    .map((s) => (
                        <DropdownMenuItem key={s.key} onSelect={() => set(s.key)}>
                            <span
                                className="size-2 rounded-full"
                                style={{ backgroundColor: s.color }}
                                aria-hidden
                            />
                            {__(s.label)}
                        </DropdownMenuItem>
                    ))}
                <DropdownMenuSeparator />
                {options.statuses
                    .filter((s) => s.stage === 'cancelled')
                    .flatMap((s) =>
                        options.cancellation_reasons.map((r) => (
                            <DropdownMenuItem
                                key={`${s.key}-${r.value}`}
                                className="text-destructive"
                                onSelect={() => set(s.key, r.value)}
                            >
                                {__(s.label)}: {__(r.label)}
                            </DropdownMenuItem>
                        )),
                    )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
