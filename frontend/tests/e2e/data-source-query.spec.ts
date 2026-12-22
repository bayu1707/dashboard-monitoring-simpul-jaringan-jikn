import { expect, test } from '@playwright/test';
import { useFixtureTiles } from './tileFixture';

// Regresi deploy Vercel (bawaan SIKN): ?data=pilot dulu dihapus dari URL setelah peta
// dimuat, sehingga peta kembali ke sumber bawaan. Pilihan sumber harus tetap terbawa.
test('pilihan ?data=pilot tetap di URL setelah peta dimuat dan saat memilih wilayah', async ({
  page,
}) => {
  const errors: string[] = [];
  page.on('pageerror', (error) => errors.push(error.message));
  await useFixtureTiles(page);
  await page.goto('/simpul-jaringan?data=pilot');
  await expect(page.locator('.map-canvas.leaflet-container')).toBeVisible();
  await expect(page.locator('.map-footer')).toContainText('643 instansi');
  await expect(page).toHaveURL(/\/simpul-jaringan\?data=pilot$/);
  await page.locator('#desktop-province').selectOption('36');
  await expect(page.locator('.map-stage')).toHaveAttribute('data-level', 'provinsi');
  await expect(page).toHaveURL(/[?&]provinsi=36(&|$)/);
  await expect(page).toHaveURL(/[?&]data=pilot(&|$)/);
  expect(errors).toEqual([]);
});
