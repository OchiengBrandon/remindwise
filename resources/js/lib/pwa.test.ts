import { describe, expect, it } from 'vitest';
import { isIosSafari, isStandalone } from '@/lib/pwa';

describe('isIosSafari', () => {
    it('recognises Safari on iPhone and iPad (including iPadOS desktop mode)', () => {
        expect(
            isIosSafari(
                'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1',
            ),
        ).toBe(true);
        expect(
            isIosSafari(
                'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1',
            ),
        ).toBe(true);
    });

    it('ignores other iOS browsers and desktop or Android browsers', () => {
        expect(
            isIosSafari(
                'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/120.0 Mobile/15E148 Safari/604.1',
            ),
        ).toBe(false);
        expect(
            isIosSafari(
                'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Mobile Safari/537.36',
            ),
        ).toBe(false);
        expect(
            isIosSafari(
                'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15',
            ),
        ).toBe(false);
    });
});

describe('isStandalone', () => {
    const fakeWindow = (standaloneQuery: boolean, iosStandalone?: boolean) =>
        ({
            matchMedia: () => ({ matches: standaloneQuery }),
            navigator: { standalone: iosStandalone },
        }) as unknown as Window;

    it('is true for an installed app window or an iOS home-screen launch', () => {
        expect(isStandalone(fakeWindow(true))).toBe(true);
        expect(isStandalone(fakeWindow(false, true))).toBe(true);
    });

    it('is false in a normal browser tab', () => {
        expect(isStandalone(fakeWindow(false))).toBe(false);
    });
});
