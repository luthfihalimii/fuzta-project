import { expect, test, type Page } from '@playwright/test';

async function givenCart(page: Page, supportsDelivery = false): Promise<void> {
    await page.addInitScript(() => {
        localStorage.setItem('pf_branch', '1');
        if (!localStorage.getItem('pf_cart')) {
            localStorage.setItem(
                'pf_cart',
                JSON.stringify([
                    {
                        key: '1::',
                        productId: '1',
                        variantId: null,
                        variantName: null,
                        modifiers: [],
                        imageUrl: null,
                        name: 'Pizza Margherita',
                        price: 50000,
                        quantity: 1,
                    },
                ]),
            );
        }
    });

    await page.route('**/api/v1/branches', (route) =>
        route.fulfill({
            json: {
                branches: [
                    {
                        id: 1,
                        code: 'PF-01',
                        name: 'Cabang Uji',
                        opens_at: '09:00',
                        closes_at: '21:00',
                        is_open: true,
                        supports_delivery: supportsDelivery,
                    },
                ],
            },
        }),
    );
}

test('customer recovers the original cart and resumes invoice creation', async ({
    page,
}) => {
    const token = 'test-order-token';
    const order = {
        order_number: 'PF-CHECKOUT-001',
        token,
        status: 'queued',
        payment_status: 'unpaid',
        channel: 'takeaway',
        subtotal: 50000,
        delivery_fee: 0,
        total: 50000,
        items: [],
    };

    await givenCart(page);
    await page.route(`**/api/v1/orders/${token}`, (route) =>
        route.fulfill({ json: { order } }),
    );

    const attempts: Array<{ key: string; body: string | null }> = [];
    await page.route('**/api/v1/orders', async (route) => {
        attempts.push({
            key: route.request().headers()['idempotency-key'],
            body: route.request().postData(),
        });
        if (attempts.length === 1) {
            await route.abort();
        } else if (attempts.length === 2) {
            await route.fulfill({ status: 502, json: { token } });
        } else {
            await route.fulfill({
                json: {
                    order,
                    token,
                    payment_url:
                        attempts.length === 3
                            ? 'https://example.test/pay'
                            : 'https://example.test/renewed',
                    payment_expires_at: '2099-01-01T01:00:00Z',
                },
            });
        }
    });

    await page.goto('/checkout');
    await page.getByLabel('Nama', { exact: true }).fill('Pelanggan Uji');
    await page.getByLabel('Nomor HP').fill('081234567890');
    await page.getByRole('button', { name: 'Buat pesanan' }).click();
    await expect(
        page.getByRole('button', { name: 'Pulihkan pesanan' }),
    ).toBeEnabled();
    await page.getByRole('button', { name: 'Tambah Pizza Margherita' }).click();
    await page.getByRole('button', { name: 'Pulihkan pesanan' }).click();

    await expect(
        page.getByRole('button', { name: 'Coba lagi pembayaran' }),
    ).toBeVisible();
    await page.reload();
    await page.getByRole('button', { name: 'Coba lagi pembayaran' }).click();

    await expect(
        page.getByRole('link', { name: /Bayar sekarang/ }),
    ).toHaveAttribute('href', 'https://example.test/pay');
    expect(attempts).toHaveLength(3);
    expect(attempts[1]).toEqual(attempts[0]);
    expect(attempts[2]).toEqual(attempts[0]);
    const cart = await page.evaluate(() =>
        JSON.parse(localStorage.getItem('pf_cart') ?? '[]'),
    );
    expect(cart).toHaveLength(1);
    expect(cart[0].quantity).toBe(2);

    await page.evaluate(() => {
        const last = JSON.parse(
            sessionStorage.getItem('pf_last_order') ?? '{}',
        );
        last.paymentExpiresAt = '2000-01-01T00:00:00Z';
        sessionStorage.setItem('pf_last_order', JSON.stringify(last));
    });
    await page.reload();
    await expect(
        page.getByText('Tautan pembayaran kedaluwarsa.'),
    ).toBeVisible();
    await expect(
        page.getByRole('link', { name: /Bayar sekarang/ }),
    ).toHaveCount(0);
    await page.getByRole('button', { name: 'Coba lagi pembayaran' }).click();
    await expect(
        page.getByRole('link', { name: /Bayar sekarang/ }),
    ).toHaveAttribute('href', 'https://example.test/renewed');
    expect(attempts).toHaveLength(4);
    expect(attempts[3]).toEqual(attempts[0]);
});

test('pending checkout from a different account does not expose its recovery link', async ({
    page,
}) => {
    await page.addInitScript(() => {
        localStorage.setItem(
            'pf_session',
            JSON.stringify({
                token: 'different-test-account',
                user: {
                    id: '2',
                    name: 'Pelanggan Kedua',
                    phone: '081234567891',
                },
            }),
        );
        sessionStorage.setItem(
            'pf_pending_checkouts',
            JSON.stringify({
                'account:1': {
                    key: 'first-account-key',
                    customerId: '1',
                    payload: {},
                    token: 'first-account-order',
                },
            }),
        );
    });
    await page.route('**/api/v1/**', (route) =>
        route.fulfill({ json: { branches: [] } }),
    );
    await page.goto('/checkout');
    await expect(
        page.getByRole('heading', { name: 'Pesanan kamu' }),
    ).toBeVisible();
    await expect(
        page.getByRole('region', { name: 'Pemulihan pesanan' }),
    ).toHaveCount(0);
    await expect(
        page.getByRole('button', { name: 'Lihat pesanan' }),
    ).toHaveCount(0);
});

test('pickup starts with a compact branch summary and opens the invoice directly', async ({
    page,
}) => {
    await givenCart(page);
    const token = 'test-direct-invoice';
    const order = {
        order_number: 'PF-CHECKOUT-002',
        token,
        status: 'queued',
        payment_status: 'pending',
        channel: 'takeaway',
        subtotal: 50000,
        delivery_fee: 0,
        total: 50000,
        items: [],
    };
    await page.route(`**/api/v1/orders/${token}`, (route) =>
        route.fulfill({ json: { order } }),
    );
    await page.route('**/api/v1/orders', (route) =>
        route.fulfill({
            json: {
                order,
                token,
                payment_url: 'https://example.test/direct',
                payment_expires_at: '2099-01-01T01:00:00Z',
            },
        }),
    );
    await page.route('https://example.test/direct', (route) =>
        route.fulfill({
            contentType: 'text/html',
            body: '<h1>Halaman pembayaran</h1>',
        }),
    );

    await page.goto('/checkout');
    await expect(page.getByText('Ambil di Cabang Uji')).toBeVisible();
    await expect(
        page.getByRole('radio', { name: 'Ambil sendiri' }),
    ).toBeHidden();
    await page.getByRole('button', { name: 'Ubah', exact: true }).click();
    await expect(
        page.getByRole('radio', { name: 'Ambil sendiri' }),
    ).toBeChecked();
    await page.getByRole('button', { name: 'Tutup pilihan' }).click();
    await page.getByLabel('Nama', { exact: true }).fill('Pelanggan Uji');
    await page.getByLabel('Nomor HP').fill('081234567890');
    await page.getByRole('button', { name: 'Buat pesanan' }).click();
    await expect(
        page.getByRole('heading', { name: 'Halaman pembayaran' }),
    ).toBeVisible();

    await page.goBack();
    await expect(
        page.getByText(order.order_number, { exact: true }),
    ).toBeVisible();
});

test('delivery uses the saved address and quotes the cheapest courier without another area search', async ({
    page,
}) => {
    await givenCart(page, true);
    await page.addInitScript(() => {
        localStorage.setItem('pf_fulfillment', 'delivery');
        localStorage.setItem(
            'pf_session',
            JSON.stringify({
                token: 'test-customer-session',
                user: { id: '1', name: 'Pelanggan Uji', phone: '081234567890' },
            }),
        );
    });
    await page.route('**/api/v1/me/addresses', (route) =>
        route.fulfill({
            json: {
                addresses: [
                    {
                        id: 1,
                        label: 'Rumah',
                        recipient_name: 'Penerima Uji',
                        phone: '081234567890',
                        address: 'Jalan Uji Nomor 10',
                        area_id: 'AREA-001',
                        is_default: true,
                    },
                ],
            },
        }),
    );
    const quote = page.waitForRequest('**/api/v1/checkout/quote');
    await page.route('**/api/v1/checkout/quote', (route) =>
        route.fulfill({
            json: {
                options: [
                    {
                        courier_name: 'Kurir B',
                        courier_service: 'Standar',
                        fee: 20000,
                        etd: '1 hari',
                    },
                    {
                        courier_name: 'Kurir A',
                        courier_service: 'Instan',
                        fee: 10000,
                        etd: '1 jam',
                    },
                ],
            },
        }),
    );

    await page.goto('/checkout');
    expect((await quote).postDataJSON()).toMatchObject({
        branch_id: 1,
        fulfillment: 'delivery',
        destination_area_id: 'AREA-001',
    });
    await expect(page.getByText('Diantar dari Cabang Uji')).toBeVisible();
    await expect(page.getByLabel('Area / kecamatan')).toHaveValue(
        'Area tersimpan · Rumah',
    );
    await expect(page.getByLabel('Nama penerima')).toHaveValue('Penerima Uji');
    await expect(
        page.getByText('Kurir A · Instan', { exact: true }),
    ).toBeVisible();
});
