import { expect, test } from '@playwright/test';
import { signIn } from './support';

test.describe('circulation desk', () => {
    test('lend an item to a member and take it back', async ({ page }) => {
        await signIn(page, 'librarian');
        await expect(page).toHaveURL(/\/desk/);

        // "/" jumps to the member lookup from anywhere.
        await page.locator('main h1').click();
        await page.keyboard.press('/');
        const lookup = page
            .getByRole('searchbox')
            .or(page.getByLabel('Find a member by name, email or card number'));
        await expect(lookup.first()).toBeFocused();
        await page.keyboard.type('20260002');
        await page.keyboard.press('Enter');

        await expect(
            page.getByRole('heading', { name: 'Karim Mansour' }),
        ).toBeVisible();

        const lend = page.getByLabel(/Lend to Karim/);
        await lend.fill('hl-00011');
        await expect(lend).toHaveValue('HL-00011');
        await lend.press('Enter');

        await expect(
            page.getByText(/Lent "Refactoring" to Karim/),
        ).toBeVisible();
        const onLoan = page.getByRole('table', { name: 'Items on loan' });
        await expect(
            onLoan.getByRole('row', { name: /Refactoring/ }),
        ).toHaveCount(1);
        // The scan field is ready for the next item.
        await expect(lend).toBeFocused();
        await expect(lend).toHaveValue('');

        const giveBack = page.getByLabel(
            'Scan or type the barcode of a returned item',
        );
        await giveBack.fill('HL-00011');
        await giveBack.press('Enter');
        await expect(
            page.getByRole('status').filter({ hasText: 'Refactoring' }).first(),
        ).toBeVisible();
        await expect(
            onLoan.getByRole('row', { name: /Refactoring/ }),
        ).toHaveCount(0);
    });

    test('a blocked member needs a written reason to borrow', async ({
        page,
    }) => {
        await signIn(page, 'librarian');
        await page.goto('/desk?find=20260001');
        await expect(
            page.getByRole('heading', { name: 'Layla Nasser' }),
        ).toBeVisible();
        await expect(
            page.getByText('Lending is blocked for now.'),
        ).toBeVisible();

        const lend = page.getByLabel(/Lend to Layla/);
        await lend.fill('HL-00012');
        await lend.press('Enter');
        await expect(
            page.getByRole('button', { name: 'Lend anyway with a reason' }),
        ).toBeVisible();
        // Nothing was lent: the item is still on the shelf.
        await expect(
            page
                .getByRole('table', { name: 'Items on loan' })
                .getByText('Code'),
        ).toHaveCount(0);
    });

    test('an unknown barcode is reported, not ignored', async ({ page }) => {
        await signIn(page, 'librarian');
        const giveBack = page.getByLabel(
            'Scan or type the barcode of a returned item',
        );
        await giveBack.fill('HL-99999');
        await giveBack.press('Enter');
        await expect(
            page.getByText('No copy has the barcode HL-99999.'),
        ).toBeVisible();
    });
});
