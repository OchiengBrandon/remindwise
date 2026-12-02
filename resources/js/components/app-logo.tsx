import { usePage } from '@inertiajs/react';
import { BrandMark } from '@/components/brand-mark';

export default function AppLogo() {
    const { name } = usePage().props;

    return (
        <>
            <BrandMark className="size-8 rounded-lg shadow-none" />
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="mb-0.5 truncate leading-tight font-semibold">{name}</span>
            </div>
        </>
    );
}
