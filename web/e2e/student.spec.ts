import { expect, test } from '@playwright/test';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { accounts, login } from './helpers';

test.describe('student portal', () => {
  test.beforeEach(async ({ page }) => {
    await login(page, accounts.student, /\/student$/);
  });

  test('certificates list shows the issued certificate with a PDF download', async ({ page }) => {
    await page.goto('/student/certificates');

    await expect(page.getByText('EDU-DEMO-0001')).toBeVisible();

    const downloadPromise = page.waitForEvent('download');
    await page.getByRole('button', { name: /PDF/ }).first().click();
    const download = await downloadPromise;
    expect(download.suggestedFilename()).toContain('certificate-EDU-DEMO-0001');
  });

  test('learning path shows course progress', async ({ page }) => {
    await page.goto('/student/learning-paths');
    await expect(page.getByText('مسار التفاضل الكامل')).toBeVisible();
    await expect(page.getByText(/التفاضل والتكامل/).first()).toBeVisible();
  });

  test('student replies to an existing support ticket', async ({ page }) => {
    await page.goto('/student/support');
    await expect(page.getByText('مشكلة في تحميل فيديو الدرس')).toBeVisible();

    await page.getByRole('button', { name: 'رد' }).first().click();
    await page.getByPlaceholder('اكتب ردك...').fill('جربت متصفح تالت ونفس المشكلة، محتاج مساعدة.');
    await page.getByRole('button', { name: 'إرسال' }).click();

    await expect(page.getByText('تم إرسال الرد.')).toBeVisible();
  });

  test('student opens a new support ticket', async ({ page }) => {
    await page.goto('/student/support');

    const subject = `مشكلة دفع ${Date.now()}`;
    await page.getByLabel('الموضوع').fill(subject);
    await page.getByLabel('التفاصيل').fill('الدفع اترفض مرتين والفلوس اتخصمت.');
    await page.getByRole('button', { name: 'فتح تذكرة' }).click();

    await expect(page.getByText('تم فتح التذكرة، فريق الدعم هيرد عليك.')).toBeVisible();
    await expect(page.getByText(subject)).toBeVisible();
  });

  test('student uploads an assignment submission', async ({ page }) => {
    const file = path.join(os.tmpdir(), `submission-${Date.now()}.pdf`);
    fs.writeFileSync(file, '%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n');

    await page.goto('/student/assignments');
    await expect(page.getByText('واجب النهايات — تمارين 1')).toBeVisible();

    await page.getByRole('button', { name: 'تسليم الواجب' }).first().click();
    await page.locator('input[type="file"]').setInputFiles(file);
    await page.getByRole('button', { name: 'تسليم', exact: true }).click();

    await expect(page.getByText('تم تسليم الواجب.')).toBeVisible();
    await expect(page.getByText('تم التسليم').first()).toBeVisible();
  });
});
