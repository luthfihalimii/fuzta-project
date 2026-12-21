import { expect, test } from '@playwright/test';
import { authFile, unique } from './helpers';

test.use({ storageState: authFile('owner') });

test('owner records an expense and downloads the branch report', async ({
    page,
}) => {
    const reference = unique('sewa');
    await page.goto('/admin/finance');
    await page.getByLabel('Kategori').fill('Sewa');
    await page.getByLabel('Nominal (Rp)').fill('12000');
    await page.getByLabel('Nomor bukti unik').fill(reference);
    await page.getByRole('button', { name: 'Catat pengeluaran' }).click();
    await expect(page.getByText(reference, { exact: false })).toBeVisible();
    const download = page.waitForEvent('download');
    await page.getByRole('link', { name: 'Unduh Excel' }).click();
    const report = await download;
    expect(report.suggestedFilename()).toMatch(/\.xlsx$/);
    expect(await report.failure()).toBeNull();
    await page.goto('/admin/stock/production');
    await expect(page.getByRole('heading', { level: 1 })).toContainText(
        /produksi/i,
    );
});
