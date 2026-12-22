import { expect, test, type Page } from '@playwright/test';
import { readFile } from 'node:fs/promises';
import { authFile, unique } from './helpers';

test.use({ storageState: authFile('owner') });
test.setTimeout(90_000);

async function approveByDetail(page: Page, detail: string): Promise<void> {
    await page.goto('/admin/approvals');
    const request = page.getByRole('article').filter({ hasText: detail });
    await expect(
        request.getByText('Menunggu persetujuan', { exact: true }),
    ).toBeVisible();
    await request.getByRole('button', { name: 'Setujui', exact: true }).click();
    await expect(request.getByText('Disetujui', { exact: true })).toBeVisible();
}

test.describe('stock and purchasing admin flows', () => {
    test('create an ingredient, record a movement, and run a stock count', async ({
        page,
    }) => {
        const name = unique('Bahan E2E');

        await page.goto('/admin/stock/ingredients');
        await page.getByLabel('Nama bahan').fill(name);
        await page
            .getByLabel('Satuan dasar')
            .selectOption({ label: 'g — Gram' });
        await page.getByLabel('Ambang stok menipis').fill('10');
        await page.getByRole('button', { name: 'Tambah bahan' }).click();
        await expect(page.getByText(name, { exact: true })).toBeVisible();

        await page.goto('/admin/stock/movements');
        await page.getByLabel('Jenis').selectOption('opening');
        await page.getByLabel('Bahan').selectOption({ label: `${name} (g)` });
        await page.getByLabel('Jumlah').fill('100');
        await page.getByLabel('Alasan').fill('Uji e2e stok masuk');
        await page.getByRole('button', { name: 'Ajukan pergerakan' }).click();
        await expect(
            page.getByText(/Pengajuan #\d+ menunggu persetujuan owner/),
        ).toBeVisible();
        await expect(
            page.getByText('Uji e2e stok masuk', { exact: true }),
        ).toHaveCount(0);
        await approveByDetail(page, 'Uji e2e stok masuk');

        await page.goto('/admin/stock/counts');
        await page.getByLabel(`Hitung ${name}`).fill('95');
        await page.getByRole('button', { name: 'Simpan opname' }).click();
        await expect(page.getByText(/opname|berhasil/i).first()).toBeVisible();

        await page.goto('/admin/reports/stock');
        await page
            .getByRole('combobox', { name: 'Bahan', exact: true })
            .selectOption({ label: name });
        await page.getByRole('button', { name: 'Terapkan' }).click();
        const summary = page.getByRole('region', {
            name: 'Bahan terbuang dan selisih opname',
            exact: true,
        });
        const row = summary.getByRole('row').filter({ hasText: name });
        await expect(row.getByRole('cell', { name: '5 g' })).toBeVisible();
        await row
            .getByRole('link', { name: `Lihat rincian ${name} di PF-01` })
            .click();
        await expect(
            page
                .getByRole('combobox', { name: 'Cabang', exact: true })
                .locator('option:checked'),
        ).toHaveText(/PF-01/);
        await expect(
            page.getByRole('heading', {
                name: 'Rincian bahan terbuang dan selisih opname',
            }),
        ).toBeFocused();
        await expect(
            page
                .getByRole('region', {
                    name: 'Rincian bahan terbuang dan selisih opname',
                })
                .getByText(/Opname #/),
        ).toBeVisible();

        const download = page.waitForEvent('download');
        await page.getByRole('link', { name: 'Unduh CSV' }).click();
        const file = await download;
        expect(file.suggestedFilename()).toMatch(/^laporan-stok-.*\.csv$/);
        expect(await readFile(await file.path(), 'utf8')).toContain(name);
    });

    test('adds opening stock and carries the branch and ingredient into each task', async ({
        page,
    }) => {
        const name = unique('Mozzarella');
        await page.goto('/admin/stock/ingredients');
        await page.getByLabel('Nama bahan').fill(name);
        await page
            .getByLabel('Satuan dasar')
            .selectOption({ label: 'g — Gram' });
        await page
            .getByLabel(/stok awal/i)
            .and(page.getByRole('checkbox'))
            .check();
        await page
            .getByLabel('Cabang stok awal')
            .selectOption({ label: 'Pizza Fuzta Pusat' });
        await page.getByLabel('Jumlah stok awal').fill('125');
        const reason = unique('Stok awal uji');
        await page.getByLabel('Alasan stok awal').fill(reason);
        await page.getByRole('button', { name: 'Tambah bahan' }).click();
        await expect(page.getByText(name, { exact: true })).toBeVisible();
        await approveByDetail(page, reason);
        await page.goto('/admin/stock/ingredients');
        const row = page.getByRole('listitem').filter({ hasText: name });
        await expect(row.getByText('125 g', { exact: true })).toBeVisible();
        const history = await row
            .getByRole('link', { name: 'Riwayat' })
            .getAttribute('href');
        const purchase = await row
            .getByRole('link', { name: 'Terima stok' })
            .getAttribute('href');
        const transfer = await row
            .getByRole('link', { name: 'Transfer' })
            .getAttribute('href');

        await page.goto(history!);
        await expect(page.getByText(reason, { exact: true })).toBeVisible();
        await page.goto(purchase!);
        await expect(
            page.getByLabel('Bahan').first().locator('option:checked'),
        ).toHaveText(`${name} (g)`);
        await page.goto(transfer!);
        await expect(
            page.getByLabel('Bahan').first().locator('option:checked'),
        ).toHaveText(`${name} (g)`);
        await expect(
            page.getByLabel('Cabang asal').locator('option:checked'),
        ).toHaveText('Pizza Fuzta Pusat');
    });

    test('receive a purchase and see it in the purchase list', async ({
        page,
    }) => {
        await page.goto('/admin/purchases/create');

        const reference = unique('NOTA');
        await expect(page.getByLabel('Nomor batch')).toBeHidden();
        await page.getByText(/Nomor batch dan kedaluwarsa/).click();
        await page.getByLabel('Nomor batch').fill(reference);
        await page
            .getByLabel('Kedaluwarsa')
            .fill(await page.getByLabel('Tanggal terima').inputValue());
        await page.getByLabel('Nomor nota').fill(reference);
        await page.getByLabel('Pemasok').selectOption({ index: 1 });
        await page
            .getByLabel('Bahan')
            .first()
            .selectOption({ label: 'Tepung Terigu (g)' });
        await page.getByLabel('Jumlah').first().fill('5');
        await page.getByLabel('Harga satuan').first().fill('10000');
        await page.getByRole('button', { name: 'Ajukan penerimaan' }).click();

        await expect(
            page.getByText(/Pengajuan #\d+ menunggu persetujuan owner/),
        ).toBeVisible();
        await page.goto('/admin/purchases');
        await expect(page.getByRole('link', { name: reference })).toHaveCount(
            0,
        );
        await approveByDetail(page, reference);
        await page.goto('/admin/purchases');
        await expect(page.getByRole('link', { name: reference })).toBeVisible();
        await page.getByRole('link', { name: reference }).click();
        await page.getByLabel('Nomor faktur atau nota').fill(reference);
        await page.getByRole('button', { name: 'Konfirmasi faktur' }).click();
        await expect(page.getByText(/Sisa utang/)).toContainText('50.000');
        await page.getByLabel('Nomor bukti unik').fill(unique('Bayar'));
        await page.getByLabel('Jumlah yang dibayar').fill('20000');
        await page.getByRole('button', { name: 'Catat pembayaran' }).click();
        await expect(page.getByText(/Sisa utang/)).toContainText('30.000');
        await page.getByText(/Riwayat dan bukti/).click();
        await expect(page.getByText(/Catat pembayaran · Bayar/)).toBeVisible();
        await page.getByLabel('Nomor bukti unik').fill(unique('Lunas'));
        await page.getByLabel('Jumlah yang dibayar').fill('30000');
        await page.getByRole('button', { name: 'Catat pembayaran' }).click();
        await expect(page.getByText('Lunas', { exact: true })).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'Catat pembayaran' }),
        ).toHaveCount(0);
    });

    test('create, dispatch, and receive a stock transfer', async ({ page }) => {
        const ingredient = unique('Bahan Transfer E2E');

        // Seed stock in branch PF-01 first.
        await page.goto('/admin/stock/ingredients');
        await page.getByLabel('Nama bahan').fill(ingredient);
        await page
            .getByLabel('Satuan dasar')
            .selectOption({ label: 'g — Gram' });
        await page.getByLabel('Ambang stok menipis').fill('1');
        await page.getByRole('button', { name: 'Tambah bahan' }).click();

        await page.goto('/admin/stock/movements');
        await page.getByLabel('Jenis').selectOption('opening');
        await page
            .getByLabel('Bahan')
            .selectOption({ label: `${ingredient} (g)` });
        await page.getByLabel('Jumlah').fill('100');
        const reason = unique('Stok awal uji transfer');
        await page.getByLabel('Alasan').fill(reason);
        await page.getByRole('button', { name: 'Ajukan pergerakan' }).click();
        await expect(
            page.getByText(/Pengajuan #\d+ menunggu persetujuan owner/),
        ).toBeVisible();
        await approveByDetail(page, reason);

        await page.goto('/admin/stock/transfers');
        await page
            .getByLabel('Cabang asal')
            .selectOption({ label: 'Pizza Fuzta Pusat' });
        await page
            .getByLabel('Cabang tujuan')
            .selectOption({ label: 'Pizza Fuzta Cabang 2' });
        await page
            .getByLabel('Bahan')
            .selectOption({ label: `${ingredient} (g)` });
        await page.getByLabel('Jumlah').fill('10');
        await page.getByRole('button', { name: 'Buat transfer' }).click();

        const card = page
            .locator('article')
            .filter({ hasText: ingredient })
            .first();
        await expect(card).toBeVisible();

        await card.getByRole('button', { name: 'Kirim' }).click();
        await page
            .getByRole('dialog', { name: 'Kirim transfer' })
            .getByRole('button', { name: 'Kirim' })
            .click();
        await expect(
            card.getByText('Dalam perjalanan', { exact: true }),
        ).toBeVisible();

        await card.getByRole('button', { name: 'Terima' }).click();
        await page
            .getByRole('dialog', { name: 'Terima transfer' })
            .getByRole('button', { name: 'Terima' })
            .click();
        await expect(card.getByText('Diterima', { exact: true })).toBeVisible();
    });

    test('create a recipe for a product', async ({ page }) => {
        const product = unique('Produk Resep E2E');
        await page.goto('/admin/catalog/products/create');
        await page.getByLabel('Kategori').selectOption({ label: 'Pizza' });
        await page.getByLabel('Nama produk').fill(product);
        await page.getByLabel('Harga dasar (IDR)').fill('42000');
        await page.getByRole('button', { name: 'Tambah produk' }).click();
        await expect(
            page.getByRole('link', { name: product, exact: true }),
        ).toBeVisible();

        await page.goto('/admin/stock/recipes');

        await page.getByLabel('Jenis target').selectOption({ index: 0 });
        await page
            .getByRole('combobox', { name: 'Target', exact: true })
            .selectOption({ label: product });
        await page.getByLabel('Bahan').first().selectOption({ index: 1 });
        await page.getByLabel('Jumlah').first().fill('25');
        await page.getByRole('button', { name: 'Simpan resep' }).click();

        await expect(page.getByText(/resep/i).first()).toBeVisible();
    });

    test('cashier can submit a receipt to the approval queue', async ({
        browser,
    }) => {
        const context = await browser.newContext({
            storageState: authFile('cashier'),
        });
        const page = await context.newPage();

        await page.goto('/pos/purchases');
        await page.getByLabel('Pemasok').selectOption({ index: 1 });
        await page
            .getByLabel('Bahan')
            .first()
            .selectOption({ label: 'Tepung Terigu (g)' });
        await page.getByLabel('Jumlah').first().fill('2');
        await page.getByLabel('Harga satuan').first().fill('5000');
        await page.getByRole('button', { name: 'Ajukan penerimaan' }).click();

        await expect(
            page.getByText(/Pengajuan #\d+ menunggu persetujuan owner/),
        ).toBeVisible();
        await context.close();
    });
});
