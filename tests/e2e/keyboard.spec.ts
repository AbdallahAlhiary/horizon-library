import { expect, test } from '@playwright/test';
import { signIn } from './support';

test.describe('keyboard', () => {
    test('the skip link is the first stop and moves focus to the content', async ({
        page,
    }) => {
        // Runs in all three engines. Desktop Safari only tabs to links with
        // Option-Tab unless "Press Tab to highlight each item" is on, and some
        // WebKit builds (Windows) keep that default. So first ask the engine,
        // on a bare page, whether Tab reaches links at all.
        const probe = await page.context().newPage();
        await probe.setContent('<a href="#x">link</a><button>button</button>');
        await probe.keyboard.press('Tab');
        const tabReachesLinks = await probe.evaluate(
            () => document.activeElement?.tagName === 'A',
        );
        await probe.close();

        await signIn(page, 'member');
        const skip = page.getByRole('link', { name: 'Skip to content' });
        // Wait for the app to render before pressing Tab.
        await expect(skip).toBeAttached();
        if (tabReachesLinks) {
            await page.keyboard.press('Tab');
        } else {
            // The link must still be the first thing in the tab order.
            expect(
                await page.evaluate(() =>
                    document
                        .querySelector(
                            'a[href], button, input, select, textarea, [tabindex]:not([tabindex="-1"])',
                        )
                        ?.textContent?.trim(),
                ),
            ).toBe('Skip to content');
            await skip.focus();
        }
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
