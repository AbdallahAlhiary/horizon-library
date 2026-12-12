import { expect, test } from '@playwright/test';
import { signIn } from './support';

test.describe('member portal', () => {
    test('a member sees their loans and the reason a renewal is refused', async ({
        page,
    }) => {
        await signIn(page, 'member');
        await expect(page).toHaveURL(/\/my-library/);
        await expect(
            page.getByRole('heading', { name: 'My library' }),
        ).toBeVisible();
        const loans = page.getByRole('table', { name: 'Items on loan' });
        await expect(
            loans.getByText('Designing Data-Intensive Applications'),
        ).toBeVisible();
        await expect(
            loans.getByText(/Overdue items cannot be renewed/),
        ).toBeVisible();
        await expect(loans.getByRole('button', { name: /Renew/ })).toHaveCount(
            0,
        );
    });

    test('a member places a hold on a title that is all out, then cancels it', async ({
        page,
    }) => {
        await signIn(page, 'member');
        await page.goto('/catalogue');
        await page.getByLabel(/Search by title/).fill('Dune');
        await page.getByRole('button', { name: 'Search' }).click();
        await page.getByRole('link', { name: /^Dune/ }).first().click();

        await page.getByRole('button', { name: 'Place a hold' }).click();
        await expect(
            page.getByText(/You are number\s*3\s*in the queue/).first(),
        ).toBeVisible();

        await page.goto('/my-library');
        await page.getByRole('button', { name: /Cancel hold/ }).click();
        const dialog = page.getByRole('dialog');
        await expect(dialog).toBeVisible();
        await dialog.getByRole('button', { name: 'Cancel hold' }).click();
        await expect(dialog).toBeHidden();
        await expect(page.getByText('No holds')).toBeVisible();
    });

    test('a member cannot open staff or admin pages', async ({ page }) => {
        await signIn(page, 'member');
        for (const path of ['/desk', '/members', '/admin/staff']) {
            const response = await page.goto(path);
            expect(response?.status(), path).toBe(403);
            await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
        }
    });
});
