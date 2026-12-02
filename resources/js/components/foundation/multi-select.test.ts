import { describe, expect, it } from 'vitest';
import { splitPasted } from './multi-select';

describe('splitPasted', () => {
    it('splits on commas, semicolons, tabs and newlines and de-duplicates', () => {
        expect(splitPasted('vip, gold;vip\nnew\tlead ')).toEqual(['vip', 'gold', 'new', 'lead']);
    });
});
