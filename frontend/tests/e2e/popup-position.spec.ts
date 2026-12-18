import { expect, test, type Locator, type Page } from '@playwright/test';
import { openFixtureMap, useApiFixture, waitForMapMotion } from './apiFixture';
import { expectPopupAnchor } from './popupAnchor';

test.beforeEach(async ({ page }) => { await useApiFixture(page); });

async function stableHover(page: Page, pin: Locator) {
  const motion = await pin.evaluateHandle(element => {
    const before = element.getBoundingClientRect();
    const state = { maxShift: 0, done: false };
    const start = performance.now();
    const sample = () => {
      const current = element.getBoundingClientRect();
      state.maxShift = Math.max(state.maxShift, Math.hypot(current.x - before.x, current.y - before.y));
      if (performance.now() - start < 1000) requestAnimationFrame(sample);
      else state.done = true;
    };
    requestAnimationFrame(sample);
    return state;
  });
  await pin.hover();
  await expect(page.locator('.instansi-popup')).toBeVisible();
  await expect.poll(() => motion.evaluate(state => state.done)).toBe(true);
  expect(await motion.evaluate(state => state.maxShift), 'Hover tidak menggeser marker/peta, termasuk selama popup dibuka').toBeLessThanOrEqual(1);
  await motion.dispose();
  const id = await pin.getAttribute('data-instansi-id');
  await expectPopupAnchor(page, id!);
  const card = await page.locator('.instansi-leaflet-popup').boundingBox();
  const canvas = await page.locator('.map-canvas').boundingBox();
  const toolbar = await page.locator('.map-toolbar').boundingBox();
  expect(card!.x).toBeGreaterThanOrEqual(canvas!.x);
  expect(card!.x + card!.width).toBeLessThanOrEqual(canvas!.x + canvas!.width + 1);
  expect(card!.y).toBeGreaterThanOrEqual(toolbar!.y + toolbar!.height);
  expect(card!.y + card!.height).toBeLessThanOrEqual(canvas!.y + canvas!.height + 1);
}

for (const viewport of [{ width: 1440, height: 680 }, { width: 1280, height: 600 }]) {
  test(`Sabu Raijua ${viewport.width}x${viewport.height}: hover berulang tetap diam dan detail dapat dibuka`, async ({ page }, info) => {
    await page.setViewportSize(viewport);
    await openFixtureMap(page, '/simpul-jaringan?provinsi=53&kabKota=53.20');
    const pin = page.locator('[data-instansi-id]').first();
    for (let attempt = 0; attempt < 2; attempt++) {
      await stableHover(page, pin);
      await page.locator('.instansi-popup').getByRole('link', { name: 'Lihat detail' }).hover();
      await expect(page.locator('.instansi-popup')).toBeVisible();
      if (!attempt) await page.getByRole('button', { name: 'Tutup popup' }).click();
    }
    await page.screenshot({ path: info.outputPath('sabu-hover-stabil.png') });
    await page.locator('.instansi-popup').getByRole('link', { name: 'Lihat detail' }).click();
    await expect(page.locator('#profile-title')).toContainText('Sabu Raijua');
  });
}

test('Empat tepi peta: kartu menyesuaikan sisi, panah tetap terhubung dan hover tidak memindahkan peta', async ({ page }, info) => {
  await page.setViewportSize({ width: 1440, height: 680 });
  await openFixtureMap(page, '/simpul-jaringan?provinsi=53&kabKota=53.20');
  const pin = page.locator('[data-instansi-id]').first();
  const canvas = (await page.locator('.map-canvas').boundingBox())!;
  const targets = [
    { name: 'top', x: canvas.x + canvas.width * .6, y: canvas.y + 90 },
    { name: 'bottom', x: canvas.x + canvas.width * .6, y: canvas.y + canvas.height - 80 },
    { name: 'left', x: canvas.x + 80, y: canvas.y + canvas.height * .55 },
    { name: 'right', x: canvas.x + canvas.width - 80, y: canvas.y + canvas.height * .55 },
  ];
  for (const target of targets) {
    const before = (await pin.boundingBox())!;
    const dx = target.x - before.x - before.width / 2;
    const dy = target.y - before.y - before.height / 2;
    const x = dx >= 0 ? canvas.x + 40 : canvas.x + canvas.width - 40;
    const y = dy >= 0 ? canvas.y + 160 : canvas.y + canvas.height - 80;
    await page.mouse.move(x, y);
    await page.mouse.down();
    await page.mouse.move(x + dx, y + dy, { steps: 20 });
    // Hentikan gerakan sebelum melepas mouse agar inertia tidak mengubah posisi sasaran.
    await page.waitForTimeout(200);
    await page.mouse.up();
    await waitForMapMotion(page);
    await stableHover(page, pin);
    await page.screenshot({ path: info.outputPath(`popup-edge-${target.name}.png`) });
    await page.getByRole('button', { name: 'Tutup popup' }).click();
  }
});
