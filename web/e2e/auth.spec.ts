import { expect, test } from '@playwright/test';
import { accounts, login } from './helpers';

test.describe('authentication', () => {
  test('teacher signs in and sees the dashboard with live charts', async ({ page }) => {
    await login(page, accounts.teacher, /\/teacher$/);

    await expect(page.getByText('طلاب نشطون')).toBeVisible();
    await expect(page.locator('svg.recharts-surface').first()).toBeVisible();
    await expect(page.getByText('الإيراد آخر 6 شهور')).toBeVisible();
  });

  test('student signs in and lands on the student space', async ({ page }) => {
    await login(page, accounts.student, /\/student$/);
    await expect(page.locator('body')).toContainText('بوابة الطالب');
  });

  test('wrong password shows an error instead of signing in', async ({ page }) => {
    await page.goto('/login');
    await page.locator('#email').fill(accounts.teacher.email);
    await page.locator('#password').fill('wrong-password');
    await page.locator('button[type="submit"]').click();

    await expect(page).toHaveURL(/\/login/);
    await expect(page.locator('p.bg-rose-50')).toBeVisible();
  });

  test('logout returns to the login screen and protects the dashboard', async ({ page }) => {
    await login(page, accounts.teacher, /\/teacher$/);
    await page.getByRole('button', { name: /خروج|تسجيل الخروج|Logout/i }).first().click();
    await expect(page).toHaveURL(/\/login/);

    await page.goto('/teacher');
    await expect(page).toHaveURL(/\/login/);
  });
});
