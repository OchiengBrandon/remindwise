import { describe, expect, it } from 'vitest';
import { capsuleHeights } from './capsule-chart';
import { dotLayout } from './dot-matrix';
import { timelinePosition, timelineWindow } from './pill-timeline';

const series = [
    { key: 'a', label: 'A', color: 'red' },
    { key: 'b', label: 'B', color: 'blue' },
];

describe('chart helpers', () => {
    it('scales capsules to the tallest column', () => {
        expect(
            capsuleHeights({ key: 'x', label: 'x', values: { a: 5, b: 5 } }, series, 20),
        ).toEqual([25, 25]);
        expect(capsuleHeights({ key: 'x', label: 'x', values: {} }, series, 0)).toEqual([0, 0]);
    });

    it('fits the busiest column into the dot rows', () => {
        const { unit, dots } = dotLayout(
            [
                { key: '1', label: '1', values: { a: 30, b: 10 } },
                { key: '2', label: '2', values: { a: 1, b: 0 } },
            ],
            series,
            10,
        );
        expect(unit).toBe(4);
        expect(dots).toEqual([
            [8, 2],
            [1, 0],
        ]);
    });

    it('places items on an hour axis', () => {
        const at = (h: number, m = 0) => new Date(2026, 11, 3, h, m);
        const items = [
            { id: '1', label: 'A', start: at(9), end: at(9, 30) },
            { id: '2', label: 'B', start: at(11), end: at(11, 30) },
        ];
        const range = timelineWindow(items);
        expect(range).toEqual({ from: 9, to: 12 });
        expect(timelinePosition(items[1], range)).toEqual({
            left: (120 / 180) * 100,
            width: (30 / 180) * 100,
        });
    });
});
