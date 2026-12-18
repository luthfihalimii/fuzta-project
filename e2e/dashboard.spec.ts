import { expect, test } from '@playwright/test';
import { authFile } from './helpers';

test.use({ storageState: authFile('owner') });

test('sidebar keeps the current page accessible when compact and closes on mobile', async ({
    page,
}) => {
    await page.goto('/admin');
    const menu = page.getByRole('navigation', { name: 'Menu' });
    const width = await menu.evaluate((el) => el.clientWidth);
    await page.getByRole('button', { name: 'Ringkas sidebar' }).click();
    await expect
        .poll(() => menu.evaluate((el) => el.clientWidth))
        .toBeLessThan(width);
    await expect(menu.getByRole('link', { name: 'Ringkasan' })).toHaveAttribute(
        'aria-current',
        'page',
    );
    await page.reload();
    const products = menu.getByRole('link', { name: 'Produk' });
    await products.hover();
    await expect(products.locator('span[aria-hidden]')).toBeVisible();
    await page.getByRole('button', { name: 'Buka sidebar' }).click();
    await expect.poll(() => menu.evaluate((el) => el.clientWidth)).toBe(width);
    await page.setViewportSize({ width: 375, height: 750 });
    await expect(menu).toBeHidden();
    const trigger = page.getByRole('button', { name: 'Menu', exact: true });
    await trigger.click();
    await expect(menu).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(trigger).toBeFocused();
    await expect(menu).toBeHidden();
    await trigger.click();
    await page.getByRole('button', { name: 'Tutup menu' }).click();
    await expect(menu).toBeHidden();
});

test('stock search and status filters work together', async ({ page }) => {
    await page.goto('/admin');
    const search = page.getByRole('searchbox');
    await search.fill('pf-01');
    await page.getByRole('button', { name: 'Habis', exact: true }).click();
    await expect(
        page.getByRole('link', { name: 'Lihat stok Keju Mozzarella PF-01' }),
    ).toBeVisible();
    await expect(
        page.getByRole('link', { name: 'Lihat stok Keju Mozzarella PF-02' }),
    ).toBeHidden();
    await search.fill('tidak-ada-bahan-ini');
    await expect(page.getByRole('status')).toContainText('Tidak ada stok');
    await search.clear();
    await page.getByRole('button', { name: 'Semua', exact: true }).click();
    await expect(page.getByRole('table')).toBeVisible();
});

test('sales branch and period carry through to the report', async ({
    page,
}) => {
    await page.goto('/admin');
    const period = page.getByRole('combobox', { name: 'Periode grafik' });
    const branch = page.getByRole('combobox', { name: 'Cabang penjualan' });
    await period.selectOption('30');
    const [id] = await branch.selectOption({ index: 1 });
    await expect(page).toHaveURL('/admin?branch=' + id);
    await expect(branch).toHaveValue(id);
    await expect(period).toHaveValue('30');
    await page.getByRole('link', { name: 'Lihat laporan periode ini' }).click();
    await expect(
        page.getByRole('heading', { name: 'Laporan penjualan' }),
    ).toBeVisible();
    const params = new URL(page.url()).searchParams;
    expect(params.get('branch')).toBe(id);
    expect(
        Date.parse(params.get('to')!) - Date.parse(params.get('from')!),
    ).toBe(29 * 86400000);
});
