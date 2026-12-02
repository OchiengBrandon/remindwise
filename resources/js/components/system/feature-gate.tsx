import { useFeature } from '@/lib/features';
import { useCan } from '@/lib/permissions';

/**
 * Renders children only when the feature is on and, if given, the user holds the permission
 * (spec 23 §8). Switched-off features simply disappear; `fallback` can explain or upsell instead.
 */
export function FeatureGate({
    feature,
    permission,
    children,
    fallback = null,
}: {
    feature: string;
    permission?: string;
    children: React.ReactNode;
    fallback?: React.ReactNode;
}) {
    const isOn = useFeature();
    const can = useCan();

    return (
        <>{isOn(feature) && (permission === undefined || can(permission)) ? children : fallback}</>
    );
}
