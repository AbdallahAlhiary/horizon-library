import { expect, test } from '@playwright/test';
import { signIn } from './support';

test.describe('keyboard', () => {
    test('the skip link is the first stop and moves focus to the content', async ({
        page,
    }) => {
        // Runs in all three engines. Desktop Safari itself only tabs to links with
        // Option-Tab unless "Press Tab to highlight each item" is on; that is a
        // Safari setting, and the link is the first stop either way.
        await signIn(page, 'member');
        await page.keyboard.press('Tab');
        const skip = page.getByRole('link', { name: 'Skip to content' });
        await expect(skip).toBeFocused();
        await expect(skip).toBeInViewport();
        await page.keyboard.press('Enter');
        await expect(page).toHaveURL(/#main$/);
    });

    test('a dialog traps focus, closes on Escape and gives focus back', async ({
        page,
    }) => {
        await signIn(page, 'librarian');
        await page.goto('/catalogue');
        await page.getByLabel(/Search by title/).fill('Refactoring');
        await page.keyboard.press('Enter');
        await page
            .getByRole('link', { name: /^Refactoring/ })
            .first()
            .click();
        const open = page.getByRole('button', { name: /Change status/ });
        await open.focus();
        await page.keyboard.press('Enter');
        const dialog = page.getByRole('dialog');
        await expect(dialog).toBeVisible();
        expect(
            await dialog.evaluate((d) => d.contains(document.activeElement)),
        ).toBe(true);
        for (let i = 0; i < 6; i++) {
            await page.keyboard.press('Tab');
            expect(
                await dialog.evaluate((d) =>
                    d.contains(document.activeElement),
                ),
            ).toBe(true);
        }
        await page.keyboard.press('Escape');
        await expect(dialog).toBeHidden();
        await expect(open).toBeFocused();
    });

    test('the whole desk flow works without a mouse', async ({ page }) => {
        await signIn(page, 'librarian');
        await page.goto('/catalogue');
        // The shortcut works once the page has hydrated; on a slow host the
        // first key press can land before that, so press again until it does.
        const lookup = page.locator('#member-lookup');
        await expect(async () => {
            await page.keyboard.press('/');
            await expect(lookup).toBeFocused({ timeout: 1_000 });
        }).toPass();
        await page.keyboard.type('Tariq');
        await page.keyboard.press('Enter');
        await expect(
            page.getByRole('link', { name: /Tariq Shami/ }),
        ).toBeVisible();
        await page.getByRole('link', { name: /Tariq Shami/ }).focus();
        await page.keyboard.press('Enter');
        const lend = page.getByLabel(/Lend to Tariq/);
        await expect(lend).toBeFocused();
        await page.keyboard.type('HL-00012');
        await page.keyboard.press('Enter');
        await expect(page.getByText(/Lent "Code" to Tariq/)).toBeVisible();
    });
});
