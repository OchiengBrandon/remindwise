import { act, render, renderHook, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useDebounce } from '@/hooks/use-debounce';
import { filtersToQuery } from '@/hooks/use-filters';
import { useLocalDraft } from '@/hooks/use-local-draft';
import { useSelection } from '@/hooks/use-selection';
import { Can } from './can';
import { FeatureGate } from './feature-gate';
import { OfflineBanner } from './offline-banner';
import { trickle } from './page-loader';
import { expiryState, WARN_BEFORE_MINUTES } from './session-expiry-modal';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: { translations: {}, can: ['users.view'], features: ['workflows'] } }),
    router: { on: () => () => undefined, get: vi.fn(), visit: vi.fn(), reload: vi.fn() },
}));

describe('useSelection', () => {
    const keys = ['a', 'b', 'c', 'd', 'e'];

    it('toggles single rows and ranges with shift', () => {
        const { result } = renderHook(() => useSelection(keys));
        act(() => result.current.toggle('b'));
        act(() => result.current.toggle('d', { range: true }));
        expect([...result.current.selected].sort()).toEqual(['b', 'c', 'd']);
        act(() => result.current.toggle('c'));
        expect(result.current.isSelected('c')).toBe(false);
    });

    it('selects the page then all matching, and clears', () => {
        const { result } = renderHook(() => useSelection(keys));
        act(() => result.current.togglePage());
        expect(result.current.allOnPage).toBe(true);
        act(() => result.current.selectAllMatching());
        expect(result.current.allMatching).toBe(true);
        act(() => result.current.toggle('a'));
        expect(result.current.allMatching).toBe(false);
        act(() => result.current.clear());
        expect(result.current.count).toBe(0);
    });
});

describe('useDebounce', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    it('emits the latest value after the delay', () => {
        const { result, rerender } = renderHook(({ v }) => useDebounce(v, 250), {
            initialProps: { v: 'a' },
        });
        rerender({ v: 'ab' });
        rerender({ v: 'abc' });
        expect(result.current).toBe('a');
        act(() => vi.advanceTimersByTime(250));
        expect(result.current).toBe('abc');
    });
});

describe('useLocalDraft', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        window.localStorage.clear();
    });
    afterEach(() => vi.useRealTimers());

    it('saves, restores and clears a draft', () => {
        const first = renderHook(() => useLocalDraft('form-x', { name: '' }));
        expect(first.result.current.hasDraft).toBe(false);
        act(() => first.result.current.save({ name: 'Draft' }));
        act(() => vi.advanceTimersByTime(800));
        first.unmount();

        const second = renderHook(() => useLocalDraft('form-x', { name: '' }));
        expect(second.result.current.draft).toEqual({ name: 'Draft' });
        act(() => second.result.current.clear());
        expect(second.result.current.hasDraft).toBe(false);
        expect(window.localStorage.getItem('rw.draft.form-x')).toBeNull();
    });
});

describe('pure helpers', () => {
    it('drops empty filters', () => {
        expect(
            filtersToQuery({ q: 'x', status: '', tags: [], branch: ['1'], none: undefined }),
        ).toEqual({ q: 'x', branch: ['1'] });
    });

    it('computes session expiry states', () => {
        const start = 0;
        expect(expiryState(start, 30, 10 * 60_000)).toBe('active');
        expect(expiryState(start, 30, (30 - WARN_BEFORE_MINUTES) * 60_000 + 1)).toBe('warning');
        expect(expiryState(start, 30, 30 * 60_000)).toBe('expired');
    });

    it('trickles toward but never past 90%', () => {
        let w = 8;
        for (let i = 0; i < 200; i++) w = trickle(w);
        expect(w).toBeLessThanOrEqual(90);
        expect(w).toBeGreaterThan(89);
    });
});

describe('OfflineBanner', () => {
    it('appears when the browser goes offline', () => {
        const spy = vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(true);
        render(<OfflineBanner />);
        expect(screen.queryByRole('status')).toBeNull();
        spy.mockReturnValue(false);
        act(() => {
            window.dispatchEvent(new Event('offline'));
        });
        expect(screen.getByRole('status')).toHaveTextContent('offline');
        spy.mockRestore();
    });
});

describe('Can', () => {
    it('renders children only with every permission', () => {
        const { container } = render(
            <>
                <Can permission="users.view">visible</Can>
                <Can permission={['users.view', 'roles.manage']} fallback="hidden">
                    nope
                </Can>
            </>,
        );
        expect(container.textContent).toBe('visiblehidden');
    });
});

describe('FeatureGate', () => {
    it('needs the feature on and the permission held', () => {
        const { container } = render(
            <>
                <FeatureGate feature="workflows">a</FeatureGate>
                <FeatureGate feature="campaigns" fallback="b">
                    x
                </FeatureGate>
                <FeatureGate feature="workflows" permission="users.view">
                    c
                </FeatureGate>
                <FeatureGate feature="workflows" permission="roles.manage" fallback="d">
                    y
                </FeatureGate>
            </>,
        );
        expect(container.textContent).toBe('abcd');
    });
});
