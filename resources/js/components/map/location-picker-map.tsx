import 'leaflet/dist/leaflet.css';
import L from 'leaflet';
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png';
import markerIcon from 'leaflet/dist/images/marker-icon.png';
import markerShadow from 'leaflet/dist/images/marker-shadow.png';
import { useEffect } from 'react';
import { MapContainer, Marker, TileLayer, useMap, useMapEvents } from 'react-leaflet';

export type LatLng = { lat: number; lng: number };

const pin = L.icon({
    iconUrl: markerIcon,
    iconRetinaUrl: markerIcon2x,
    shadowUrl: markerShadow,
    iconSize: [25, 41],
    iconAnchor: [12, 41],
});

function ClickToPlace({ onPick }: { onPick: (value: LatLng) => void }) {
    useMapEvents({
        click(event) {
            onPick({ lat: event.latlng.lat, lng: event.latlng.lng });
        },
    });

    return null;
}

function Recenter({ value }: { value: LatLng | null }) {
    const map = useMap();
    useEffect(() => {
        if (value) map.setView([value.lat, value.lng], Math.max(map.getZoom(), 15));
    }, [map, value]);

    return null;
}

/** Leaflet map (lazy chunk): click to drop the pin, drag the marker to adjust. */
export default function LocationPickerMap({
    value,
    fallbackCenter,
    tileUrl,
    attribution,
    onPick,
    label,
}: {
    value: LatLng | null;
    fallbackCenter: LatLng;
    tileUrl: string;
    attribution: string;
    onPick: (value: LatLng) => void;
    label: string;
}) {
    const center = value ?? fallbackCenter;

    return (
        <MapContainer
            center={[center.lat, center.lng]}
            zoom={value ? 15 : 6}
            className="h-64 w-full rounded-md border"
            aria-label={label}
            scrollWheelZoom={false}
        >
            <TileLayer url={tileUrl} attribution={attribution} />
            <ClickToPlace onPick={onPick} />
            <Recenter value={value} />
            {value && (
                <Marker
                    position={[value.lat, value.lng]}
                    icon={pin}
                    draggable
                    eventHandlers={{
                        dragend(event) {
                            const point = (event.target as L.Marker).getLatLng();
                            onPick({ lat: point.lat, lng: point.lng });
                        },
                    }}
                />
            )}
        </MapContainer>
    );
}
