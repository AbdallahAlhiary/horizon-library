import { expect, test } from '@playwright/test';
import { expectAccessible, signIn } from './support';

test.describe('welcome', () => {
    test('a visitor walks in as a librarian with one press', async ({
        page,
    }) => {
        await page.goto('/');
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(
            'Every book knows its way back',
        );
        await page.getByRole('button', { name: /Enter as Omar/ }).click();
        await expect(page).toHaveURL(/\/desk/);
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
    });
});

test.describe('quick search', () => {
    test('finds a book, a person and a page from the keyboard', async ({
        page,
    }) => {
        await signIn(page, 'librarian');
        await page.goto('/overdue');
        const box = page.getByRole('combobox', { name: /^Find a title/ });
        const open = async () =>
            expect(async () => {
                await page.keyboard.press('Control+k');
                await expect(box).toBeFocused({ timeout: 1_000 });
            }).toPass();

        await open();
        await expectAccessible(page);
        await page.keyboard.type('dune');
        await expect(page.getByRole('option', { name: /Dune/ })).toBeVisible();
        await page.keyboard.press('Enter');
        await expect(
            page.getByRole('heading', { level: 1, name: 'Dune' }),
        ).toBeVisible();

        await open();
        await page.keyboard.type('karim');
        await expect(
            page.getByRole('option', { name: /Karim Mansour/ }),
        ).toBeVisible();
        await page.keyboard.press('Enter');
        await expect(
            page.getByRole('heading', { name: 'Karim Mansour' }),
        ).toBeVisible();

        await open();
        await page.keyboard.type('hold sh');
        await page.keyboard.press('Enter');
        await expect(page).toHaveURL(/\/hold-shelf/);
    });

    test('a member never finds other people', async ({ page }) => {
        await signIn(page, 'member');
        const found = await page.request.get('/search?q=karim');
        expect(await found.json()).toEqual({ titles: [], members: [] });
    });
});

test.describe('overview', () => {
    test('the charts answer the keyboard and show their numbers as tables', async ({
        page,
    }) => {
        await signIn(page, 'admin');
        await page.goto('/overview');

        const flow = page.getByRole('region', { name: 'Lent and returned' });
        const chart = flow.getByRole('img');
        await chart.focus();
        await page.keyboard.press('ArrowLeft');
        await expect(flow.getByText(/lent/i).first()).toBeVisible();
        await flow.getByText('12 weeks').click();
        await expect(chart).toHaveAccessibleName(/read each week/);
        await flow.getByRole('button', { name: /table/i }).click();
        await expect(
            flow.getByRole('columnheader', { name: 'Week' }),
        ).toBeVisible();
    });

    test('a book on the due horizon opens the person who has it', async ({
        page,
    }) => {
        await signIn(page, 'librarian');
        await page.goto('/overview');
        await page
            .getByRole('link', {
                name: /Designing Data-Intensive Applications, lent to Layla Nasser/,
            })
            .click();
        await expect(
            page.getByRole('heading', { name: 'Layla Nasser' }),
        ).toBeVisible();
    });
});

test.describe('look', () => {
    test('the light and dark switch is remembered', async ({ page }) => {
        await page.emulateMedia({ colorScheme: 'light' });
        await signIn(page, 'member');
        const html = page.locator('html');
        await expect(html).not.toHaveClass(/dark/);
        await page.getByRole('button', { name: /dark/i }).click();
        await expect(html).toHaveClass(/dark/);
        await page.reload();
        await expect(html).toHaveClass(/dark/);
    });

    test('books on the shelf link to their pages', async ({ page }) => {
        await signIn(page, 'member');
        await page.goto('/catalogue?view=shelf');
        await page
            .getByRole('list', { name: 'Fiction, by author' })
            .getByRole('link', { name: /^Dune/ })
            .click();
        await expect(
            page.getByRole('heading', { level: 1, name: 'Dune' }),
        ).toBeVisible();
    });
});
