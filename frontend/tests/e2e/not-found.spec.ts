import { expect, test } from '@playwright/test';

test('alamat yang tidak ada menampilkan halaman 404 berbahasa Indonesia', async ({
  page,
}) => {
  const response = await page.goto('/halaman-yang-tidak-ada');
  expect(response?.status()).toBe(404);
  await expect(
    page.getByRole('heading', { name: 'Halaman tidak ditemukan' }),
  ).toBeVisible();
  await page
    .getByRole('link', { name: /Kembali ke peta Simpul Jaringan/ })
    .click();
  await expect(page).toHaveURL(/\/simpul-jaringan/);
});

test('ID simpul yang tidak ada dijawab 404 dengan pesan yang jelas', async ({
  page,
}) => {
  const response = await page.goto('/simpul-jaringan/simpul-tidak-ada');
  expect(response?.status()).toBe(404);
  await expect(
    page.getByRole('heading', { name: 'Simpul tidak ditemukan' }),
  ).toBeVisible();
});
