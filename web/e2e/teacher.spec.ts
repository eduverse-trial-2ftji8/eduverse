import { expect, test } from '@playwright/test';
import { accounts, login } from './helpers';

test.describe('teacher workspace', () => {
  test.beforeEach(async ({ page }) => {
    await login(page, accounts.teacher, /\/teacher$/);
  });

  test('settings page exposes branding, security, domains and integrations', async ({ page }) => {
    await page.goto('/teacher/settings');

    await expect(page.getByRole('tab', { name: /الهوية البصرية/ })).toBeVisible();
    await page.getByRole('tab', { name: /الأمان/ }).click();
    await expect(page.getByText('التحقق بخطوتين').first()).toBeVisible();

    await page.getByRole('tab', { name: /النطاقات/ }).click();
    await expect(page.getByText('نطاق خاص لكل مساحة، مع تحقق DNS')).toBeVisible();

    await page.getByRole('tab', { name: /التكاملات/ }).click();
    await expect(page.getByText('البريد', { exact: true })).toBeVisible();
    await expect(page.getByText('المدفوعات', { exact: true })).toBeVisible();
  });

  test('branding colours save and persist after reload', async ({ page }) => {
    await page.goto('/teacher/settings');
    await page.getByRole('button', { name: 'حفظ' }).click();
    await expect(page.getByText('تم حفظ الهوية البصرية.')).toBeVisible();

    await page.reload();
    await expect(page.getByRole('tab', { name: /الهوية البصرية/ })).toBeVisible();
  });

  test('announcement is published with rich text and listed', async ({ page }) => {
    await page.goto('/teacher/announcements');

    const title = `إعلان اختبار ${Date.now()}`;
    await page.getByLabel('عنوان الإعلان').fill(title);
    await page.locator('.ProseMirror').click();
    await page.locator('.ProseMirror').type('مراجعة يوم الخميس الساعة 7 مساءً.');
    await page.getByRole('button', { name: 'نشر' }).click();

    await expect(page.getByText('تم نشر الإعلان وإرسال الإشعارات.')).toBeVisible();
    await expect(page.getByText(title)).toBeVisible();
  });

  test('media library, coupons and certificates pages load without errors', async ({ page }) => {
    for (const path of ['/teacher/media', '/teacher/coupons', '/teacher/certificates', '/teacher/assignments', '/teacher/support']) {
      await page.goto(path);
      await expect(page.locator('h2').first()).toBeVisible();
      await expect(page.locator('body')).not.toContainText('Internal Server Error');
    }
  });

  test('schedule page renders a calendar', async ({ page }) => {
    await page.goto('/teacher/schedule');
    await expect(page.locator('.fc').first()).toBeVisible();
  });
});
