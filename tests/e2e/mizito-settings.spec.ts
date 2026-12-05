import { randomUUID } from 'node:crypto';
import { expect, test } from '@playwright/test';

test('a DailyFlow user can test a Mizito connection and sync from Settings', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/register');
    await page.locator('#name').fill('Mizito Tester');
    await page.locator('#email').fill(randomUUID() + '@example.test');
    await page.locator('#password').fill('DailyFlow-test-2026!');
    await page.locator('#passwordConfirmation').fill('DailyFlow-test-2026!');
    await page.locator('button[type=submit]').click();
    await expect(page).toHaveURL(/\/today$/);

    let checkedSavedConnection = false;
    await page.route('**/api/v1/integrations/mizito**', async route => {
        const path = new URL(route.request().url()).pathname;
        const summary = { connected: false, source_project_id: null, source_project_name: null, local_project_id: null, last_synced_at: null };
        if (path.endsWith('/test')) {
            if (route.request().postDataJSON().mizito_token === 'invalid-sample') {
                return route.fulfill({ status: 422, json: { message: 'توکن میزیتو معتبر نیست.' } });
            }
            const input = route.request().postDataJSON();
            if (input.mizito_token) {
                expect(input).toEqual({ mizito_token: 'fixture-token' });
            } else {
                expect(input).toEqual({});
                checkedSavedConnection = true;
            }

            return route.fulfill({
                json: { ...summary, connected: true, projects: [{ id: 'm1', name: 'تیم محصول' }, { id: 'm2', name: 'عملیات' }] },
            });
        }
        if (path.endsWith('/sync')) {
            expect(route.request().postDataJSON()).toEqual({ source_project_id: 'm1', local_project_id: 7 });

            return route.fulfill({ json: {
                ...summary, connected: true, source_project_id: 'm1', source_project_name: 'تیم محصول',
                local_project_id: 7, last_synced_at: '2026-12-05T10:00:00Z',
                counts: { created: 1, updated: 0, unchanged: 0, skipped: 0 },
            } });
        }

        return route.fulfill({ json: { ...summary, local_projects: [{ id: 7, name: 'کارهای تیم' }] } });
    });

    await page.goto('/settings');
    await page.getByRole('button', { name: 'اتصال میزیتو' }).click();
    const token = page.getByLabel('توکن نشست میزیتو');
    const testConnection = page.getByRole('button', { name: 'تست اتصال' });
    await expect(testConnection).toBeDisabled();
    await token.fill('invalid-sample');
    await testConnection.click();
    await expect(page.getByRole('alert')).toHaveText('توکن میزیتو معتبر نیست.');
    await token.fill('fixture-token');
    await testConnection.click();
    await expect(page.getByText('اتصال تست شد. پروژه‌ها آمادهٔ انتخاب‌اند.')).toBeVisible();
    await expect(token).toHaveCount(0);
    await page.getByRole('button', { name: 'تعویض توکن', exact: true }).click();
    await expect(token).toBeVisible();
    await page.getByRole('button', { name: 'انصراف از تعویض' }).click();
    await expect(token).toHaveCount(0);

    const sync = page.getByRole('button', { name: 'همگام‌سازی تسک‌ها' });
    await expect(sync).toBeDisabled();
    await page.getByLabel('پروژهٔ مبدأ در میزیتو').selectOption({ label: 'تیم محصول' });
    await page.getByLabel('مقصد تسک‌های جدید').selectOption({ label: 'کارهای تیم' });
    await page.getByRole('button', { name: 'بررسی مجدد اتصال' }).click();
    await expect.poll(() => checkedSavedConnection).toBe(true);
    await expect(sync).toBeEnabled();
    await expect(page.getByLabel('پروژهٔ مبدأ در میزیتو')).toHaveValue('m1');
    await expect(page.getByLabel('مقصد تسک‌های جدید')).toHaveValue('7');
    await sync.click();
    await expect(page.getByText('همگام‌سازی انجام شد.')).toBeVisible();
    await expect(page.getByText('آخرین سینک:', { exact: false })).toBeVisible();
    await expect(page.locator('dd').first()).toHaveText('۱');
});
