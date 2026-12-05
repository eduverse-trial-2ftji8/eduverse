import { expect, Page } from '@playwright/test';
import crypto from 'node:crypto';

export const accounts = {
  teacher: { email: 'teacher@eduverse.test', password: 'password' },
  student: { email: 'sara@eduverse.test', password: 'password' },
  parent: { email: 'youssef@eduverse.test', password: 'password' },
  admin: { email: 'admin@eduverse.test', password: 'password' },
};

export async function login(page: Page, account: { email: string; password: string }, expectPath?: RegExp) {
  await page.goto('/login');
  await page.locator('#email').fill(account.email);
  await page.locator('#password').fill(account.password);
  await page.locator('button[type="submit"]').click();
  if (expectPath) await expect(page).toHaveURL(expectPath);
}

/** RFC 6238 TOTP so the suite can drive the real 2FA login flow. */
export function totp(secret: string, at: number = Date.now(), step = 30, digits = 6): string {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  const clean = secret.replace(/=+$/, '').toUpperCase().replace(/\s/g, '');
  let bits = '';
  for (const char of clean) {
    const value = alphabet.indexOf(char);
    if (value < 0) continue;
    bits += value.toString(2).padStart(5, '0');
  }
  const bytes: number[] = [];
  for (let index = 0; index + 8 <= bits.length; index += 8) {
    bytes.push(parseInt(bits.slice(index, index + 8), 2));
  }

  const counter = Math.floor(at / 1000 / step);
  const buffer = Buffer.alloc(8);
  buffer.writeUInt32BE(Math.floor(counter / 2 ** 32), 0);
  buffer.writeUInt32BE(counter % 2 ** 32, 4);

  const hmac = crypto.createHmac('sha1', Buffer.from(bytes)).update(buffer).digest();
  const offset = hmac[hmac.length - 1] & 0xf;
  const binary = (hmac.readUInt32BE(offset) & 0x7fffffff) % 10 ** digits;
  return binary.toString().padStart(digits, '0');
}
