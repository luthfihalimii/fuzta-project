import { expect, test } from '@playwright/test';
import { authFile, unique } from './helpers';

test.use({ storageState: authFile('owner') });

test('owner records an expense and downloads the branch report', async ({
    page,
}) => {
    const reference = unique('sewa');
    await page.goto('/admin/finance');
    await expect(page.getByLabel('Kategori')).toBeHidden();
    await page.getByRole('button', { name: 'Catat pengeluaran' }).click();
    await page.getByLabel('Kategori').fill('Sewa');
    await page.getByLabel('Nominal (Rp)').fill('12000');
    await page.getByLabel('Nomor bukti unik').fill(reference);
    await page.getByRole('button', { name: 'Simpan pengeluaran' }).click();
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
test('owner can read reports and stock on a narrow phone', async ({ page }) => {
    await page.setViewportSize({ width: 360, height: 800 });
    for (const route of [
        'finance',
        'stock/production',
        'purchases',
        'purchases/create',
    ]) {
        await page.goto('/admin/' + route);
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
        if (route === 'finance')
            await page
                .getByRole('button', { name: 'Catat pengeluaran' })
                .click();
        for (const summary of await page
            .locator('main details > summary')
            .all()) {
            if ((await summary.locator('..').getAttribute('open')) !== null)
                continue;
            await summary.focus();
            await summary.press('Enter');
            await expect(summary.locator('..')).toHaveAttribute('open', '');
        }
        expect(
            await page.evaluate(() => document.documentElement.scrollWidth),
        ).toBeLessThanOrEqual(360);
    }
});
