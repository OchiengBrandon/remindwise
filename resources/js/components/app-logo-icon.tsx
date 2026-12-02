import type { SVGAttributes } from 'react';

/** Default product mark (a message bubble with a clock hand); replaced by `platform.product_logo` when set. */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 32 32" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <path d="M16 3C8.82 3 3 8.37 3 15c0 3.2 1.36 6.1 3.58 8.25L5.5 28.2a.8.8 0 0 0 1.13.9l5.08-2.4c1.35.4 2.79.6 4.29.6 7.18 0 13-5.37 13-12S23.18 3 16 3Zm0 3.2c5.19 0 9.4 3.94 9.4 8.8s-4.21 8.8-9.4 8.8c-1.35 0-2.63-.27-3.79-.75l-.37-.15-2.47 1.17.53-2.4-.33-.3C7.75 19.86 6.6 17.53 6.6 15c0-4.86 4.21-8.8 9.4-8.8Zm-.1 2.6a1.3 1.3 0 0 0-1.3 1.3v4.43c0 .4.18.77.5 1.02l3.2 2.5a1.3 1.3 0 1 0 1.6-2.05l-2.7-2.11V10.1a1.3 1.3 0 0 0-1.3-1.3Z" />
        </svg>
    );
}
