import { expect, type Page } from '@playwright/test';

/** Ujung panah mengikuti tepi marker pada setiap arah penempatan kartu. */
export async function expectPopupAnchor(page: Page, id: string) {
  await expect.poll(async () => {
    const pin = await page.locator(`[data-instansi-id="${id}"]`).boundingBox();
    const tip = await page.locator('.leaflet-popup-tip-container').boundingBox();
    const placement = await page.locator('.instansi-leaflet-popup').getAttribute('data-popup-placement');
    if (!pin || !tip) return Infinity;
    const point = placement === 'bottom'
      ? [tip.x + tip.width / 2, tip.y, pin.x + pin.width / 2, pin.y + pin.height]
      : placement === 'right'
        ? [tip.x, tip.y + tip.height / 2, pin.x + pin.width, pin.y + pin.height / 2]
        : placement === 'left'
          ? [tip.x + tip.width, tip.y + tip.height / 2, pin.x, pin.y + pin.height / 2]
          : [tip.x + tip.width / 2, tip.y + tip.height, pin.x + pin.width / 2, pin.y];
    return Math.max(Math.abs(point[0]! - point[2]!), Math.abs(point[1]! - point[3]!));
  }).toBeLessThanOrEqual(2);
}
