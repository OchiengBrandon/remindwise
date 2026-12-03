import { describe, expect, it } from 'vitest';
import { changedChannels } from '@/hooks/use-live';

describe('changedChannels', () => {
    it('reports only channels whose stamp moved since the last check', () => {
        const previous = new Map([
            ['messages', 'a'],
            ['inbox', ''],
        ]);
        expect(changedChannels(previous, { messages: 'b', inbox: '' })).toEqual(['messages']);
        expect(changedChannels(previous, { messages: 'a', inbox: 'x' })).toEqual(['inbox']);
    });

    it('treats the first answer for a channel as the starting point, not a change', () => {
        expect(changedChannels(new Map(), { messages: 'a', notifications: '' })).toEqual([]);
    });
});
