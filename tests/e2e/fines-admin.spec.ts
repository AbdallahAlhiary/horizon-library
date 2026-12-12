import { expect, test } from '@playwright/test';
import { signIn } from './support';

async function openKarim(page: import('@playwright/test').Page) {
    await page.goto('/members?q=20260002');
    await page
        .getByRole('link', { name: 'Karim Mansour', exact: true })
        .click();
    await expect(
        page.getByRole('heading', { name: 'Karim Mansour' }),
    ).toBeVisible();
}

test.describe('fines', () => {
    test('a librarian can take a payment but cannot waive', async ({
        page,
    }) => {
        await signIn(page, 'librarian');
        await openKarim(page);
        await expect(page.getByRole('button', { name: 'Waive' })).toHaveCount(
            0,
        );

        await page.getByRole('button', { name: 'Take payment' }).click();
        const dialog = page.getByRole('dialog', { name: 'Take a payment' });
        await dialog.getByLabel('Amount in dinars').fill('0.400');
        await dialog.getByRole('button', { name: 'Record payment' }).click();
        await expect(dialog).toBeHidden();
        await expect(page.getByText('JOD 0.600 to pay')).toBeVisible();
    });

    test('an administrator must give a reason to waive, and it is audited', async ({
        page,
    }) => {
        await signIn(page, 'admin');
        await openKarim(page);
        await page.getByRole('button', { name: 'Waive' }).click();
        const dialog = page.getByRole('dialog', { name: 'Waive a fine' });
        await dialog.getByRole('button', { name: 'Waive amount' }).click();
        await expect(
            dialog.getByText('Write down why this amount is being waived.'),
        ).toBeVisible();

        await dialog
            .getByLabel('Reason for the waiver')
            .fill('Hospital stay, letter seen at the desk');
        await dialog.getByRole('button', { name: 'Waive amount' }).click();
        await expect(dialog).toBeHidden();
        await expect(page.getByText('Settled')).toBeVisible();

        await page.goto('/admin/audit');
        await expect(page.getByText('Waived a fine').first()).toBeVisible();
        await expect(
            page.getByText(/Hospital stay, letter seen at the desk/).first(),
        ).toBeVisible();
    });
});

test.describe('administration', () => {
    test('lending rules save and show what changed', async ({ page }) => {
        await signIn(page, 'admin');
        await page.goto('/admin/rules');
        const adult = page.locator('form').filter({
            has: page.getByRole('button', { name: 'Save Adult rules' }),
        });
        await adult.getByLabel('Loan period in days').fill('28');
        await adult.getByRole('button', { name: 'Save Adult rules' }).click();
        await expect(
            page.getByText('Rules for Adult members are saved.', {
                exact: false,
            }),
        ).toBeVisible();
        await page.reload();
        await expect(adult.getByLabel('Loan period in days')).toHaveValue('28');
    });

    test('a librarian is kept out of the admin workspace', async ({ page }) => {
        await signIn(page, 'librarian');
        await expect(
            page.getByRole('link', { name: 'Staff accounts' }),
        ).toHaveCount(0);
        const response = await page.goto('/admin/rules');
        expect(response?.status()).toBe(403);
    });
});
