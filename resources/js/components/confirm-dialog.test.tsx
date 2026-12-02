import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { ConfirmDialog } from './confirm-dialog';

vi.mock('@inertiajs/react', () => ({ usePage: () => ({ props: { translations: {} } }) }));

describe('ConfirmDialog', () => {
    it('requires typing the confirmation text before confirming', async () => {
        const onConfirm = vi.fn();
        render(
            <ConfirmDialog
                trigger={<button>Open</button>}
                title="Delete everything?"
                confirmLabel="Delete"
                confirmText="DELETE"
                onConfirm={onConfirm}
            />,
        );

        await userEvent.click(screen.getByText('Open'));
        const confirm = screen.getByRole('button', { name: 'Delete' });
        expect(confirm).toBeDisabled();

        await userEvent.type(screen.getByLabelText('Type DELETE to confirm'), 'DELETE');
        expect(confirm).toBeEnabled();
        await userEvent.click(confirm);
        expect(onConfirm).toHaveBeenCalledOnce();
    });
});
