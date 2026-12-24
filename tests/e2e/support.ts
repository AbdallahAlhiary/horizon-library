import fs from 'node:fs';
import path from 'node:path';
import AxeBuilder from '@axe-core/playwright';
import { expect, type BrowserContext, type Page } from '@playwright/test';

export type Role = 'member' | 'librarian' | 'admin';

/** Every demo account uses the same password outside production. */
export const PASSWORD = process.env.E2E_PASSWORD ?? 'password';

/** How the sign-in page names each demo account. */
const DEMO_LABEL: Record<Role, string> = {
    member: 'Member',
    librarian: 'Librarian',
    admin: 'Administrator',
};

type Cookies = Awaited<ReturnType<BrowserContext['cookies']>>;
const sessionDir = path.join('test-results', '.sessions');

function saved(role: Role): Cookies | null {
    try {
        return JSON.parse(
            fs.readFileSync(path.join(sessionDir, `${role}.json`), 'utf8'),
        ) as Cookies;
    } catch {
        return null;
    }
}

/**
 * Sign in through the real form once per role, then reuse that session,
 * kept on disk because Playwright restarts its worker after a failure. The
 * login route allows only a few attempts a minute, as it should. Pass fresh
 * for a test that ends the session.
 */
export async function signIn(page: Page, role: Role, fresh = false) {
    const cookies = fresh ? null : saved(role);
    if (cookies) {
        await page.context().addCookies(cookies);
        await page.goto('/dashboard');
        if (!page.url().includes('/login')) {
            await expect(page.locator('h1').first()).toBeVisible();
            return;
        }
    }
    await page.goto('/login');
    if (process.env.E2E_DEMO_BUTTONS) {
        // Against the hosted demo: use the sign-in page's own "Fill in"
        // button, so the test never needs to know the shared password.
        await page
            .getByRole('button', {
                name: new RegExp(`^${DEMO_LABEL[role]}\\b`),
            })
            .click();
        await expect(page.getByLabel('Email address')).toHaveValue(
            `${role}@horizon.test`,
        );
    } else {
        await page.getByLabel('Email address').fill(`${role}@horizon.test`);
        await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
    }
    await page.getByRole('button', { name: 'Sign in', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
    await expect(page.locator('h1').first()).toBeVisible();
    if (!fresh) {
        fs.mkdirSync(sessionDir, { recursive: true });
        fs.writeFileSync(
            path.join(sessionDir, `${role}.json`),
            JSON.stringify(await page.context().cookies()),
        );
    }
}

/** The page must fit the window: nothing may push it sideways. */
export async function expectNoSidewaysScroll(page: Page) {
    const overflow = await page.evaluate(
        () => document.documentElement.scrollWidth - window.innerWidth,
    );
    expect(overflow, 'page scrolls sideways').toBeLessThanOrEqual(0);
}

/** WCAG 2.2 A and AA rules from axe, with no exceptions. */
export async function expectAccessible(page: Page) {
    await page.waitForLoadState('networkidle');
    await page.evaluate(() => document.fonts.ready);
    // Measure the settled page, not a frame halfway through an entrance.
    await page.evaluate(() =>
        Promise.all(
            document
                .getAnimations()
                .filter((a) => a.effect?.getTiming().iterations !== Infinity)
                .map((a) => a.finished),
        ),
    );
    const results = await new AxeBuilder({ page })
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
        .analyze();
    const problems = results.violations.map(
        (v) =>
            `${v.id}: ${v.help} (${v.nodes.map((n) => n.target.join(' ')).join(', ')})`,
    );
    expect(problems, problems.join('\n')).toEqual([]);
}
