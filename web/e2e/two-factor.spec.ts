import { expect, test } from '@playwright/test';
import { accounts, login, totp } from './helpers';

test.describe('two-factor authentication', () => {
  test('teacher enables 2FA, then signs in with a TOTP code', async ({ page }) => {
    await login(page, accounts.teacher, /\/teacher$/);

    await page.goto('/teacher/settings');
    await page.getByRole('tab', { name: /الأمان/ }).click();
    await page.getByRole('button', { name: /تفعيل التحقق بخطوتين/ }).click();

    const secret = (await page.locator('code').first().innerText()).trim();
    expect(secret.length).toBeGreaterThan(15);

    await page.getByLabel('كود التحقق').fill(totp(secret));
    await page.getByRole('button', { name: /تأكيد وتفعيل/ }).click();

    await expect(page.getByText(/احفظ أكواد الاسترجاع/)).toBeVisible();

    // Sign out and back in: the login flow must now demand a code.
    await page.getByRole('button', { name: /خروج|تسجيل الخروج|Logout/i }).first().click();
    await expect(page).toHaveURL(/\/login/);

    await page.locator('#email').fill(accounts.teacher.email);
    await page.locator('#password').fill(accounts.teacher.password);
    await page.locator('button[type="submit"]').click();

    await expect(page.getByText('التحقق بخطوتين')).toBeVisible();

    // A wrong code must not get in.
    await page.locator('#code').fill('000000');
    await page.locator('button[type="submit"]').click();
    await expect(page.locator('#code')).toBeVisible();

    // The real code does.
    await page.locator('#code').fill(totp(secret));
    await page.locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/teacher$/);
  });
});
