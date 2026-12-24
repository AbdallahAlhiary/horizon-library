import { expect, test } from '@playwright/test';
import {
    expectAccessible,
    expectNoSidewaysScroll,
    signIn,
    type Role,
} from './support';

const pages: Record<Role | 'guest', string[]> = {
    guest: ['/', '/login'],
    member: [
        '/my-library',
        '/catalogue',
        '/catalogue?view=shelf',
        '/catalogue/19',
        '/settings/profile',
    ],
    librarian: [
        '/overview',
        '/desk',
        '/desk?member=4',
        '/hold-shelf',
        '/overdue',
        '/members',
        '/members/4',
        '/members/new',
        '/titles/new',
        '/titles/19/edit',
    ],
    admin: ['/admin/staff', '/admin/rules', '/admin/closures', '/admin/audit'],
};

const sizes = [
    { name: 'phone', width: 390, height: 844 },
    { name: 'tablet', width: 768, height: 1024 },
    { name: 'laptop', width: 1280, height: 800 },
];

for (const [role, paths] of Object.entries(pages) as [
    Role | 'guest',
    string[],
][]) {
    for (const scheme of ['light', 'dark'] as const) {
        test(`${role} pages pass axe in ${scheme}`, async ({ page }) => {
            await page.emulateMedia({ colorScheme: scheme });
            if (role !== 'guest') await signIn(page, role);
            for (const path of paths) {
                await test.step(path, async () => {
                    await page.goto(path);
                    await expectAccessible(page);
                });
            }
        });
    }

    test(`${role} pages fit phone, tablet and laptop`, async ({ page }) => {
        // Every page at every size in one test: against the hosted demo that
        // is up to 27 loads, so allow about five seconds for each.
        test.setTimeout(Math.max(30_000, paths.length * sizes.length * 5_000));
        if (role !== 'guest') await signIn(page, role);
        for (const size of sizes) {
            await page.setViewportSize(size);
            for (const path of paths) {
                await test.step(`${path} at ${size.name}`, async () => {
                    await page.goto(path);
                    await page.waitForLoadState('networkidle');
                    await expectNoSidewaysScroll(page);
                    await expect(
                        page.locator('main h1, h1').first(),
                    ).toBeVisible();
                });
            }
        }
    });
}
