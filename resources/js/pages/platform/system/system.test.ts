import { describe, expect, it } from 'vitest';
import { queueRows, statusStyle } from './index';

describe('system health helpers', () => {
    it('reads queue rows from the queues check', () => {
        const rows = [{ queue: 'sms', size: 2, lag_seconds: 30, status: 'ok' as const }];
        expect(
            queueRows([
                {
                    key: 'queues',
                    label: 'Queues',
                    status: 'ok',
                    summary: '',
                    meta: { queues: rows },
                    duration_ms: 1,
                },
            ]),
        ).toEqual(rows);
        expect(
            queueRows([
                {
                    key: 'queues',
                    label: 'Queues',
                    status: 'failing',
                    summary: '',
                    meta: { error: 'x' },
                    duration_ms: 1,
                },
            ]),
        ).toEqual([]);
        expect(queueRows([])).toEqual([]);
    });

    it('never conveys status by colour alone', () => {
        for (const style of Object.values(statusStyle)) expect(style.icon).toBeTruthy();
    });
});
