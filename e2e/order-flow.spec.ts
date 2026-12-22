import { expect, test } from '@playwright/test';
import { authFile, openShiftIfNeeded, unique } from './helpers';

test.describe('POS to kitchen order flow', () => {
    test.use({ storageState: authFile('cashier') });
    test.setTimeout(90_000);

    test('create, pay, and progress an order through the kitchen', async ({
        browser,
    }) => {
        const cashierContext = await browser.newContext({
            storageState: authFile('cashier'),
        });
        const cashier = await cashierContext.newPage();

        await openShiftIfNeeded(cashier);
        await expect(
            cashier.getByRole('heading', { name: 'POS', exact: true }),
        ).toBeVisible();

        // Add a seeded size without opening the customization dialog.
        await cashier
            .getByRole('button', {
                name: /^Tambah Reguler untuk Pizza Margherita/,
            })
            .click();
        const [orderResponse] = await Promise.all([
            cashier.waitForResponse(
                (response) =>
                    response.url().endsWith('/pos/orders') &&
                    response.request().method() === 'POST',
            ),
            cashier.getByRole('button', { name: /^Bayar/ }).click(),
        ]);
        const orderNumber = (await orderResponse.json()).order
            .order_number as string;
        expect(orderNumber).toBeTruthy();

        const payment = cashier.getByRole('dialog', { name: 'Pembayaran' });
        await expect(payment).toBeVisible();
        await payment.getByRole('button', { name: 'Konfirmasi' }).click();

        await expect(cashier.getByText('Pembayaran berhasil')).toBeVisible();
        await cashier.getByRole('button', { name: /^Lihat struk/ }).click();
        await expect(
            cashier.getByRole('dialog', { name: 'Struk pesanan' }),
        ).toBeVisible();

        await cashierContext.close();

        // Kitchen can advance the order from one board.
        const kitchenContext = await browser.newContext({
            storageState: authFile('kitchen'),
        });
        const kitchen = await kitchenContext.newPage();

        await kitchen.goto('/kitchen');

        const card = kitchen
            .locator('article')
            .filter({ hasText: orderNumber as string })
            .first();
        await expect(card).toBeVisible();

        for (const action of [
            'Terima pesanan',
            'Mulai masak',
            'Siap disajikan',
            'Selesaikan',
        ]) {
            await card.getByRole('button', { name: action }).click();
        }
        await expect(card).toHaveCount(0);
        await kitchen.getByRole('button', { name: 'Riwayat' }).click();
        await expect(card.getByText('Pesanan selesai.')).toBeVisible();

        await kitchenContext.close();
    });

    test('holds a customized cart across reloads and confirms split tender', async ({
        page,
        context,
    }) => {
        await openShiftIfNeeded(page);
        await page
            .getByRole('button', { name: 'Kustomisasi Pizza Margherita' })
            .click();
        await page.getByText('Extra Cheese', { exact: true }).click();
        await page.getByLabel('Catatan item').fill('Potong empat');
        await page.getByRole('button', { name: /Tambah ·/ }).click();
        await page.getByRole('button', { name: 'Tahan pesanan' }).click();
        await page.reload();
        await page.getByRole('button', { name: /Lanjutkan #1/ }).click();
        await page.reload();
        await expect(page.getByText('Potong empat')).toBeVisible();
        await expect(page.getByText(/Extra Cheese/)).toBeVisible();
        const pay = page.getByRole('button', { name: /^Bayar/ });
        await context.setOffline(true);
        await expect(pay).toBeDisabled();
        await context.setOffline(false);
        await pay.click();
        const dialog = page.getByRole('dialog', { name: 'Pembayaran' });
        await dialog.getByRole('button', { name: 'Tunai + QRIS' }).click();
        await dialog.getByLabel('QRIS yang sudah masuk').fill('10000');
        await dialog.getByLabel('Uang diterima').fill('100000');
        await dialog.getByRole('button', { name: 'Konfirmasi' }).click();
        await page.getByRole('button', { name: /^Lihat struk/ }).click();
        await expect(page.getByText('Porsi tunai')).toBeVisible();
    });

    test('small-screen cashier can add several items before opening the cart', async ({
        page,
    }) => {
        await page.setViewportSize({ width: 760, height: 900 });
        await openShiftIfNeeded(page);

        const shift = page.getByText(/Rincian shift · Kas seharusnya/);
        await shift.click();
        await expect(
            page.getByRole('heading', { name: /Ringkasan shift/ }),
        ).toBeVisible();
        await shift.click();
        await page.getByLabel('Cari menu').fill('tidakada123');
        await page
            .getByRole('button', { name: 'Tampilkan semua menu' })
            .click();
        const addWater = page.getByRole('button', { name: /Air Mineral/ });
        await addWater.click();
        await addWater.click();
        await expect(page.getByText('2 di keranjang')).toBeVisible();

        const cart = page.getByRole('complementary', {
            name: 'Keranjang pesanan',
        });
        await expect(cart).toBeHidden();
        await page
            .getByRole('button', { name: /Lihat pesanan.*2 item/ })
            .click();
        await expect(cart).toBeVisible();
        await expect(
            cart.getByRole('button', { name: /^Bayar/ }),
        ).toBeEnabled();
    });

    test('orders page lists the order and opens its receipt', async ({
        page,
    }) => {
        await page.goto('/pos/orders');
        await expect(
            page.getByRole('heading', { name: 'Pesanan' }),
        ).toBeVisible();
        await expect(page.locator('article').first()).toBeVisible();

        await page.getByRole('button', { name: 'Struk' }).first().click();
        await expect(page.getByText(/Pizza Fuzta/i).last()).toBeVisible();
    });

    test('recovers a saved order after a lost response and keeps cart edits', async ({
        page,
    }) => {
        await openShiftIfNeeded(page);
        await page.getByRole('button', { name: /Air Mineral/ }).click();

        let savedOrderId: number;
        await page.route(
            '**/pos/orders',
            async (route) => {
                const response = await route.fetch();
                expect(response.status()).toBe(201);
                savedOrderId = (await response.json()).order.id;
                await route.abort();
            },
            { times: 1 },
        );

        await page.getByRole('button', { name: /^Bayar/ }).click();
        await expect(
            page
                .getByRole('status')
                .filter({ hasText: 'Status pesanan belum diketahui.' }),
        ).toBeVisible();
        await page
            .getByRole('button', { name: 'Kustomisasi Pizza Margherita' })
            .click();
        await page.getByRole('button', { name: /Tambah ·/ }).click();

        const responsePromise = page.waitForResponse(
            (response) =>
                response.url().endsWith('/pos/orders') &&
                response.request().method() === 'POST',
        );
        await page.getByRole('button', { name: 'Pulihkan pesanan' }).click();
        const response = await responsePromise;
        expect(response.status()).toBe(200);
        expect((await response.json()).order.id).toBe(savedOrderId!);

        const payment = page.getByRole('dialog', { name: 'Pembayaran' });
        await payment.getByRole('button', { name: 'Batal' }).click();
        await expect(
            page.getByText('Pizza Margherita', { exact: true }),
        ).toHaveCount(2);
    });

    test('order can be cancelled before payment', async ({ page }) => {
        await openShiftIfNeeded(page);
        await page.getByRole('button', { name: /Air Mineral/ }).click();
        const [orderResponse] = await Promise.all([
            page.waitForResponse(
                (response) =>
                    response.url().endsWith('/pos/orders') &&
                    response.request().method() === 'POST',
            ),
            page.getByRole('button', { name: /^Bayar/ }).click(),
        ]);
        const orderNumber = (await orderResponse.json()).order
            .order_number as string;

        const payment = page.getByRole('dialog', { name: 'Pembayaran' });
        await expect(payment).toBeVisible();
        await payment.getByRole('button', { name: 'Batal' }).click();

        await page.goto('/pos/orders');
        const card = page
            .locator('article')
            .filter({ hasText: orderNumber })
            .first();
        await expect(card).toBeVisible();
        await card.getByRole('button', { name: 'Batalkan' }).click();

        const dialog = page.getByRole('dialog');
        await dialog.getByLabel(/alasan/i).fill('Uji e2e pembatalan');
        await dialog.getByRole('button', { name: /batalkan|simpan/i }).click();

        await expect(
            page.getByText(/dibatalkan|cancel/i).first(),
        ).toBeVisible();
    });
});

test.describe('void flow', () => {
    test.use({ storageState: authFile('cashier') });

    test('owner chooses how to handle consumed stock when voiding a prepared order', async ({
        browser,
    }) => {
        const ownerContext = await browser.newContext({
            storageState: authFile('owner'),
        });
        const owner = await ownerContext.newPage();
        await owner.goto('/admin/stock/movements');
        await owner.getByLabel('Jenis').selectOption('opening');
        await owner
            .getByLabel('Bahan')
            .selectOption({ label: 'Tepung Terigu (g)' });
        await owner.getByLabel('Jumlah').fill('100');
        const openingReason = unique('Stok awal untuk tes void');
        await owner.getByLabel('Alasan').fill(openingReason);
        await owner.getByRole('button', { name: 'Ajukan pergerakan' }).click();
        await expect(
            owner.getByText(/Pengajuan #\d+ menunggu persetujuan owner/),
        ).toBeVisible();
        await owner.goto('/admin/approvals');
        const approval = owner
            .getByRole('article')
            .filter({ hasText: openingReason });
        await approval
            .getByRole('button', { name: 'Setujui', exact: true })
            .click();
        await expect(
            approval.getByText('Disetujui', { exact: true }),
        ).toBeVisible();

        await owner.goto('/admin/stock/recipes');
        await owner.getByLabel('Jenis target').selectOption('product_variant');
        await owner
            .getByRole('combobox', { name: 'Target', exact: true })
            .selectOption({ label: 'Pizza Margherita — Reguler' });
        await owner
            .getByLabel('Bahan')
            .first()
            .selectOption({ label: 'Tepung Terigu (g)' });
        await owner.getByLabel('Jumlah').first().fill('10');
        await owner.getByRole('button', { name: 'Simpan resep' }).click();
        await expect(
            owner.getByText('Resep berhasil ditambahkan.'),
        ).toBeVisible();

        const cashierContext = await browser.newContext({
            storageState: authFile('cashier'),
        });
        const page = await cashierContext.newPage();
        await openShiftIfNeeded(page);

        await page
            .getByRole('button', { name: 'Kustomisasi Pizza Margherita' })
            .click();
        await page.getByRole('button', { name: /Tambah ·/ }).click();
        const [orderResponse] = await Promise.all([
            page.waitForResponse(
                (response) =>
                    response.url().endsWith('/pos/orders') &&
                    response.request().method() === 'POST',
            ),
            page.getByRole('button', { name: /^Bayar/ }).click(),
        ]);
        const orderNumber = (await orderResponse.json()).order
            .order_number as string;

        const payment = page.getByRole('dialog', { name: 'Pembayaran' });
        await expect(payment).toBeVisible();
        await payment.getByRole('button', { name: 'Konfirmasi' }).click();
        await expect(page.getByText('Pembayaran berhasil')).toBeVisible();

        await cashierContext.close();

        const kitchenContext = await browser.newContext({
            storageState: authFile('kitchen'),
        });
        const kitchen = await kitchenContext.newPage();
        await kitchen.goto('/kitchen');
        const kitchenOrder = kitchen
            .locator('article')
            .filter({ hasText: orderNumber });
        await kitchenOrder
            .getByRole('button', { name: 'Terima pesanan' })
            .click();
        await kitchenOrder.getByRole('button', { name: 'Mulai masak' }).click();
        await expect(
            kitchenOrder.getByRole('button', { name: 'Siap disajikan' }),
        ).toBeVisible();
        await kitchenContext.close();

        await owner.goto('/pos/orders?branch=1');

        const card = owner
            .locator('article')
            .filter({ hasText: orderNumber })
            .first();
        await expect(card).toBeVisible();
        await card.getByRole('button', { name: 'Void' }).click();

        const dialog = owner.getByRole('dialog', { name: 'Void pesanan' });
        await dialog.getByLabel('Alasan', { exact: true }).fill('Uji e2e void');
        await dialog
            .getByRole('button', { name: 'Void pesanan', exact: true })
            .click();
        await expect(dialog.getByRole('alert')).toContainText(
            'Pilih perlakuan stok',
        );
        await dialog.getByLabel('Kembalikan semua bahan yang tercatat').check();
        await dialog
            .getByLabel('Alasan semua bahan masih bisa dipakai')
            .fill('Tepung belum diolah.');
        await dialog
            .getByRole('button', { name: 'Void pesanan', exact: true })
            .click();

        await expect(owner.getByText('Pesanan di-void.')).toBeVisible();
        await expect(
            card.getByText('Dibatalkan', { exact: true }).first(),
        ).toBeVisible();
        await ownerContext.close();
    });
});

test('owner finds a paid order, records a partial refund, and sees the report', async ({
    browser,
}) => {
    const cashierContext = await browser.newContext({
        storageState: authFile('cashier'),
    });
    const cashier = await cashierContext.newPage();
    await openShiftIfNeeded(cashier);
    await cashier.getByRole('button', { name: /Air Mineral/ }).click();
    const created = cashier.waitForResponse(
        (response) =>
            response.url().endsWith('/pos/orders') &&
            response.request().method() === 'POST',
    );
    await cashier.getByRole('button', { name: /^Bayar/ }).click();
    const orderNumber = (await (await created).json()).order
        .order_number as string;
    await cashier
        .getByRole('dialog', { name: 'Pembayaran' })
        .getByRole('button', { name: 'Konfirmasi' })
        .click();
    await expect(cashier.getByText('Pembayaran berhasil')).toBeVisible();
    await cashierContext.close();

    const ownerContext = await browser.newContext({
        storageState: authFile('owner'),
    });
    const owner = await ownerContext.newPage();
    await owner.goto('/pos/orders?branch=1');
    await owner.getByLabel('Nomor pesanan', { exact: true }).fill(orderNumber);
    await Promise.all([
        owner.waitForURL(
            (url) => url.searchParams.get('order_number') === orderNumber,
        ),
        owner.getByRole('button', { name: 'Cari pesanan' }).click(),
    ]);
    const card = owner.locator('article').filter({ hasText: orderNumber });
    await card.getByRole('button', { name: 'Catat refund' }).click();
    await card.getByLabel('Nominal refund (Rp)').fill('1000');
    await card.getByLabel('Referensi bukti refund').fill(`REF-${orderNumber}`);
    await card.getByLabel('Alasan refund').fill('Refund sebagian untuk uji');
    await card
        .getByLabel('Foto bukti')
        .setInputFiles('docs/operations/screenshots/dapur.png');
    await card.getByRole('button', { name: 'Simpan catatan refund' }).click();
    await expect(card.getByText(/Refund tercatat/)).toBeVisible();
    await expect(
        card.getByRole('link', { name: /Unduh bukti refund/ }),
    ).toBeVisible();
    await expect(card.getByText('Lunas', { exact: true })).toBeVisible();
    await expect(
        card.getByRole('button', { name: 'Void', exact: true }),
    ).toHaveCount(0);

    await owner.goto('/admin/reports/sales?branch=1');
    await expect(
        owner.getByRole('heading', { name: 'Menurut tanggal transaksi (WIB)' }),
    ).toBeVisible();
    await expect(
        owner.getByText('Refund tercatat', { exact: true }),
    ).toBeVisible();
    await ownerContext.close();
});
