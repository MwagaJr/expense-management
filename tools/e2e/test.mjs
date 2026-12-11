// Drives the real UI in Chrome through the whole life of an expense, one role after another.
import { chromium } from 'playwright-core';
import assert from 'node:assert/strict';
import { mkdirSync, readFileSync, renameSync, rmSync } from 'node:fs';
import { resolve } from 'node:path';

const base = process.env.BASE_URL, password = process.env.DEMO_PASSWORD;
const media = resolve('docs/media'), samples = resolve('samples');
rmSync(`${media}/tmp`, { recursive: true, force: true });
mkdirSync(media, { recursive: true });
const size = { width: 1440, height: 900 };
const browser = await chromium.launch({ channel: 'chrome' });
const problems = [];

async function open(options = {}) {
  const context = await browser.newContext({ baseURL: base, viewport: size, ...options });
  const page = await context.newPage();
  page.on('pageerror', (e) => problems.push(e.message));
  // 401 before signing in and 409 from refused actions are expected.
  page.on('console', (m) => m.type() === 'error' && !/40[19]/.test(m.text()) && problems.push(m.text()));
  return page;
}
const beat = (page, ms = 1100) => page.waitForTimeout(ms);
const shot = async (page, name) => { await page.waitForTimeout(700); await page.locator('#caption').evaluateAll((els) => els.forEach((e) => (e.style.display = 'none'))); await page.screenshot({ path: `${media}/${name}.png` }); await page.locator('#caption').evaluateAll((els) => els.forEach((e) => (e.style.display = ''))); };
const caption = (page, text) => page.evaluate((t) => {
  let el = document.getElementById('caption');
  if (!el) { el = document.createElement('div'); el.id = 'caption'; el.style.cssText = 'position:fixed;left:50%;bottom:26px;transform:translateX(-50%);z-index:9999;padding:10px 20px;border-radius:8px;background:#10332d;color:#fff;font:500 17px Inter Variable,sans-serif;pointer-events:none'; document.body.append(el); }
  el.textContent = t;
}, text);
async function signIn(page, who) {
  await page.goto('/login');
  await page.getByLabel('Email').fill(`${who}@example.com`);
  await page.getByLabel('Password').fill(password);
  await page.getByRole('button', { name: 'Sign in' }).click();
  await page.getByRole('heading', { name: 'Dashboard' }).waitFor();
  await page.locator('app-chart canvas').first().waitFor();
}
async function signOut(page, name) {
  await page.getByRole('button', { name }).click();
  await page.getByRole('menuitem', { name: 'Sign out' }).click();
  await page.getByRole('heading', { name: 'Sign in' }).waitFor();
}
const nav = (page, name) => page.getByRole('navigation').getByRole('link', { name, exact: true }).click();
const dialog = (page, button) => page.getByRole('dialog').getByRole('button', { name: button }).click();

// --- One recorded session, start to finish
const page = await open({ recordVideo: { dir: `${media}/tmp`, size } });
await page.goto('/login');
await shot(page, '01-login');
await signIn(page, 'employee');
await caption(page, 'John, an employee, signs in');
await shot(page, '02-employee-dashboard');
await beat(page, 1600);

await page.goto('/users');
await page.getByRole('heading', { name: 'Dashboard' }).waitFor(); // employees are sent back

await caption(page, 'He photographs a restaurant receipt');
await page.getByRole('link', { name: 'New expense' }).click();
await page.getByText('Drop a receipt here').waitFor();
await beat(page);
await page.locator('input[type=file]').setInputFiles(`${samples}/restaurant-eur.png`);
await page.getByText('Check every field').waitFor({ timeout: 120_000 });
await caption(page, 'Tesseract reads it, and the fields fill themselves in');
const field = (label) => page.getByLabel(label, { exact: true }).inputValue();
assert.equal(await field('Merchant'), 'Trattoria Esempio');
assert.equal(await field('Transaction date'), '2026-12-02');
assert.equal(await field('Amount, including tax'), '43.00');
assert.equal(await field('Tax (optional)'), '3.91');
assert.match(await page.getByRole('combobox', { name: 'Currency' }).innerText(), /EUR/);
await page.getByRole('combobox', { name: 'Category' }).click();
await page.getByRole('option', { name: 'Meals' }).click();
await page.getByLabel('Description (optional)').fill('Dinner with the Milan distributor');
await shot(page, '03-receipt-ocr');
await beat(page, 2200);
await page.getByRole('button', { name: 'Save expense' }).click();
await page.getByRole('heading', { name: 'Expenses' }).waitFor();
await page.getByRole('link', { name: 'Trattoria Esempio' }).waitFor();
await shot(page, '04-expenses');
await beat(page);

await caption(page, 'The same receipt cannot be claimed twice');
await page.getByRole('link', { name: 'New expense' }).click();
await page.locator('input[type=file]').setInputFiles(`${samples}/restaurant-eur.png`);
await page.getByText('already been claimed').waitFor();
await beat(page, 1600);

await caption(page, 'He groups his expenses into a report');
await nav(page, 'My reports');
await page.getByRole('link', { name: 'New report' }).click();
await page.getByLabel('Title', { exact: true }).fill('Milan sales trip');
await page.getByText('Trattoria Esempio').waitFor();
await shot(page, '05-new-report');
await beat(page);
await page.getByRole('button', { name: 'Save report' }).click();
await page.getByRole('heading', { name: 'Milan sales trip' }).waitFor();
const reportPath = new URL(page.url()).pathname;
await caption(page, 'And submits it to his manager');
await page.getByRole('button', { name: 'Submit for approval' }).click();
const anyway = page.getByRole('dialog').getByRole('button', { name: 'Submit anyway' });
await anyway.or(page.getByRole('button', { name: 'Recall' })).waitFor();
if (await anyway.isVisible()) { await beat(page, 1500); await anyway.click(); }
await page.getByRole('button', { name: 'Recall' }).waitFor();
assert.equal(await page.getByRole('button', { name: 'Approve' }).count(), 0, 'nobody approves their own report');
await beat(page, 1600);
await signOut(page, 'John Mushi');

await signIn(page, 'manager');
await caption(page, 'Grace, his manager, has reports to review');
await shot(page, '06-manager-dashboard');
await beat(page, 1600);
await nav(page, 'Approvals');
await page.getByRole('link', { name: 'Milan sales trip' }).waitFor();
await shot(page, '07-approvals');
await page.getByRole('link', { name: 'Milan sales trip' }).click();
await page.getByRole('button', { name: 'Start review' }).click();
await page.getByRole('button', { name: 'Show receipt for Trattoria Esempio' }).click();
await page.waitForFunction(() => document.querySelector('.receipt img')?.naturalWidth > 0);
await caption(page, 'She checks the receipt beside the claim');
await shot(page, '08-approval-review');
await beat(page, 2000);
await page.getByRole('button', { name: 'Approve' }).click();
await page.getByRole('dialog').getByLabel('Comment (optional)').fill('Agreed before the trip.');
await beat(page);
await dialog(page, 'Approve');
await page.getByText('approved for the manager stage').waitFor();
await caption(page, 'Approved. It moves to Finance');
await beat(page, 1800);
await signOut(page, 'Grace Mollel');

await signIn(page, 'finance');
await caption(page, 'Farid, in Finance, does the final review');
await shot(page, '09-finance-dashboard');
await beat(page, 1600);
await nav(page, 'Approvals');
await page.getByRole('link', { name: 'Milan sales trip' }).click();
await page.getByRole('button', { name: 'Approve' }).click();
await dialog(page, 'Approve');
await page.getByRole('button', { name: 'Record payment' }).click();
await caption(page, 'Once approved, he records the bank transfer');
await page.getByLabel('Payment reference').fill('BT-2026-0412');
await shot(page, '10-record-payment');
await beat(page, 1400);
await dialog(page, 'Record payment');
await page.getByText('completed the reimbursement').waitFor();
await caption(page, 'Reimbursed, with every step on record');
await page.waitForTimeout(400);
await shot(page, '11-report-reimbursed');
await page.getByRole('heading', { name: 'History' }).scrollIntoViewIfNeeded();
await beat(page, 2200);
await nav(page, 'Reimbursements');
await page.getByRole('heading', { name: 'Reimbursements' }).waitFor();
await shot(page, '12-reimbursements');
await beat(page);
await caption(page, 'Reports export to PDF and Excel');
await nav(page, 'Financial reports');
await page.locator('app-chart canvas').waitFor();
await shot(page, '13-financial-reports');
for (const [label, magic] of [['PDF', '%PDF'], ['Excel', 'PK']]) {
  const [file] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: label }).click()]);
  assert.equal(readFileSync(await file.path()).subarray(0, magic.length).toString(), magic, `${label} download`);
}
await beat(page, 1400);

// An adjustment needs a second person.
await nav(page, 'Reimbursements');
await page.getByRole('link', { name: 'Open to pay' }).first().click();
await page.getByRole('button', { name: 'Adjust' }).first().click();
await page.getByRole('dialog').getByLabel('New amount').fill('5.00');
await page.getByRole('dialog').getByLabel('Reason').fill('Personal items on the receipt');
await dialog(page, 'Request adjustment');
await page.getByText('Waiting for an administrator').waitFor();
await signOut(page, 'Farid Hassan');

await signIn(page, 'admin');
await caption(page, 'Asha, the administrator, sees the whole organization');
await shot(page, '14-admin-dashboard');
await page.mouse.wheel(0, 500);
await beat(page, 2000);
await nav(page, 'Adjustments');
await page.getByRole('button', { name: 'Authorize' }).click();
await dialog(page, 'Authorize');
await page.getByText('Authorized').waitFor();
await nav(page, 'Policy');
await page.getByRole('cell', { name: /each month/ }).waitFor();
await caption(page, 'She sets categories, limits and departments');
await shot(page, '15-policy');
await beat(page);
await nav(page, 'People');
await page.getByText('Neema Kimaro').waitFor();
await shot(page, '16-people');
await nav(page, 'Audit log');
await page.getByText('adjustment.updated').first().waitFor();
await caption(page, 'And the audit log shows who changed what');
await shot(page, '17-audit-log');
await beat(page, 2000);
await page.goto(reportPath);
await page.getByRole('heading', { name: 'Milan sales trip' }).waitFor();
assert.equal(await page.getByRole('button', { name: 'Record payment' }).count(), 0, 'administrators do not pay');
const video = page.video();
await page.context().close();
renameSync(await video.path(), `${media}/demo.webm`);
rmSync(`${media}/tmp`, { recursive: true, force: true });

// --- Phone
const phone = await open({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
await signIn(phone, 'employee');
await shot(phone, '18-mobile-dashboard');
for (const path of ['/', '/expenses', '/expenses/new', '/reports', reportPath]) {
  await phone.goto(path);
  await phone.waitForTimeout(900);
  const spill = await phone.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  assert(spill <= 0, `${path} scrolls sideways by ${spill}px on a phone`);
}
const total = await phone.locator('tfoot td').last().boundingBox();
assert(total.x + total.width <= 390, 'the total is cut off on a phone');
await phone.evaluate(() => window.scrollTo(0, 0));
await shot(phone, '19-mobile-report');
await phone.getByRole('button', { name: 'Menu' }).click();
await shot(phone, '20-mobile-menu');
await browser.close();

assert.deepEqual(problems, [], 'browser errors');
console.log('All end-to-end checks passed.');
