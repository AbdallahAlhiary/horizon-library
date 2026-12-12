import { expect, test } from '@playwright/test';
import { signIn } from './support';

test.describe('security in the browser', () => {
    test('pages load under the strict policy with no violations', async ({
        page,
    }) => {
        const problems: string[] = [];
        page.on('console', (m) => {
            if (m.type() === 'error') problems.push(m.text());
        });
        page.on('pageerror', (e) => problems.push(String(e)));
        const response = await page.goto('/login');
        const csp = response?.headers()['content-security-policy'] ?? '';
        expect(csp).toContain("script-src 'self'");
        expect(csp).not.toContain('unsafe-inline');
        await signIn(page, 'admin');
        for (const path of [
            '/desk',
            '/catalogue/19',
            '/members/4',
            '/admin/audit',
        ]) {
            await page.goto(path);
            await page.waitForLoadState('networkidle');
        }
        expect(problems).toEqual([]);
    });

    test('signing out needs a form post, and the session really ends', async ({
        page,
    }) => {
        await signIn(page, 'librarian', true);
        await page.getByRole('button', { name: /Omar Khalil/ }).click();
        await page.getByRole('menuitem', { name: 'Sign out' }).click();
        await expect(page).toHaveURL(/\/login|\/$/);
        const response = await page.goto('/desk');
        expect(response?.url()).toContain('/login');
    });

    test('a member cannot act on another member through the page', async ({
        page,
    }) => {
        await signIn(page, 'member');
        // A real request from the member's own signed-in page, CSRF token
        // included, so only the role check can stop it.
        const status = await page.evaluate(async () => {
            const token = decodeURIComponent(
                document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '',
            );
            const r = await fetch('/desk/checkin', {
                method: 'POST',
                headers: {
                    'X-XSRF-TOKEN': token,
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ barcode: 'HL-00001' }),
            });

            return r.status;
        });
        expect(status).toBe(403);
    });
});
