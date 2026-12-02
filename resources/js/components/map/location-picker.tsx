import { usePage } from '@inertiajs/react';
import { Crosshair, ExternalLink } from 'lucide-react';
import { lazy, Suspense, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Skeleton } from '@/components/ui/skeleton';
import { useTrans } from '@/lib/i18n';
import type { LatLng } from './location-picker-map';

const LocationPickerMap = lazy(() => import('./location-picker-map'));

export function roundCoordinate(value: number): number {
    return Math.round(value * 1e7) / 1e7;
}

/** Latitude/longitude inputs + map pin + "use my location" (spec 01 §6 Branches map pin). */
export function LocationPicker({
    latitude,
    longitude,
    onChange,
    errors,
}: {
    latitude: number | null;
    longitude: number | null;
    onChange: (lat: number | null, lng: number | null) => void;
    errors?: { latitude?: string; longitude?: string };
}) {
    const __ = useTrans();
    const { map } = usePage().props;
    const [locating, setLocating] = useState(false);
    const [geoError, setGeoError] = useState<string | null>(null);
    const value =
        latitude !== null && longitude !== null ? { lat: latitude, lng: longitude } : null;

    const pick = (point: LatLng) =>
        onChange(roundCoordinate(point.lat), roundCoordinate(point.lng));

    const locate = () => {
        if (!navigator.geolocation) {
            setGeoError(__('Your browser cannot share its location.'));
            return;
        }
        setLocating(true);
        setGeoError(null);
        navigator.geolocation.getCurrentPosition(
            (position) => {
                pick({ lat: position.coords.latitude, lng: position.coords.longitude });
                setLocating(false);
            },
            () => {
                setGeoError(__('Location permission was denied.'));
                setLocating(false);
            },
        );
    };

    const parse = (raw: string): number | null => (raw.trim() === '' ? null : Number(raw));

    return (
        <div className="grid gap-3">
            <div className="grid grid-cols-2 gap-3">
                <div className="grid gap-1.5">
                    <Label htmlFor="latitude">{__('Latitude')}</Label>
                    <Input
                        id="latitude"
                        inputMode="decimal"
                        value={latitude ?? ''}
                        onChange={(e) => onChange(parse(e.target.value), longitude)}
                        aria-invalid={errors?.latitude !== undefined}
                    />
                    {errors?.latitude && (
                        <p className="text-sm text-destructive">{errors.latitude}</p>
                    )}
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="longitude">{__('Longitude')}</Label>
                    <Input
                        id="longitude"
                        inputMode="decimal"
                        value={longitude ?? ''}
                        onChange={(e) => onChange(latitude, parse(e.target.value))}
                        aria-invalid={errors?.longitude !== undefined}
                    />
                    {errors?.longitude && (
                        <p className="text-sm text-destructive">{errors.longitude}</p>
                    )}
                </div>
            </div>
            <Suspense fallback={<Skeleton className="h-64 w-full" />}>
                <LocationPickerMap
                    value={value}
                    fallbackCenter={map.default_center}
                    tileUrl={map.tile_url}
                    attribution={map.attribution}
                    onPick={pick}
                    label={__('Click the map to place the pin')}
                />
            </Suspense>
            <div className="flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={locate}
                    disabled={locating}
                >
                    <Crosshair className="size-4" aria-hidden />
                    {locating ? __('Locating…') : __('Use my current location')}
                </Button>
                {value && (
                    <Button type="button" variant="ghost" size="sm" asChild>
                        <a
                            href={`https://www.openstreetmap.org/?mlat=${value.lat}&mlon=${value.lng}#map=17/${value.lat}/${value.lng}`}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <ExternalLink className="size-4" aria-hidden />
                            {__('Open in map')}
                        </a>
                    </Button>
                )}
                {value && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() => onChange(null, null)}
                    >
                        {__('Clear pin')}
                    </Button>
                )}
                {geoError && <p className="text-sm text-destructive">{geoError}</p>}
            </div>
        </div>
    );
}
