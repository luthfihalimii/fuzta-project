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

async function givenHistoryOrder(page: Page) {
    await page.addInitScript(() => {
        localStorage.setItem(
            'pf_session',
            JSON.stringify({
                token: 'history-auth-token',
                user: { id: '1', name: 'Pelanggan Uji', phone: '081234567890' },
            }),
        );
    });
    const previous = {
        order_number: 'PF-OLD-001',
        token: 'previous-order-token',
        channel: 'takeaway',
        status: 'completed',
        payment_status: 'paid',
        total: 100000,
    };
    await page.route('**/api/v1/me/orders?page=1', (route) =>
        route.fulfill({
            json: {
                orders: [previous],
                meta: { current_page: 1, last_page: 1, per_page: 10, total: 1 },
            },
        }),
    );
    return previous;
}

test('reorder reviews current availability and merges into the cart after confirmation', async ({
    page,
}) => {
    await givenCart(page);
    const previous = await givenHistoryOrder(page);

    let previewAttempts = 0;
    await page.route(
        `**/api/v1/me/orders/${previous.token}/reorder?branch_id=1`,
        (route) => {
            expect(route.request().headers().authorization).toBe(
                'Bearer history-auth-token',
            );
            if (++previewAttempts === 1) {
                return route.fulfill({
                    status: 503,
                    json: { message: 'Gagal memeriksa katalog.' },
                });
            }
            return route.fulfill({
                json: {
                    branch: { id: 1, name: 'Cabang Uji' },
                    original_branch: { id: 2, name: 'Cabang Lama' },
                    items: [
                        {
                            product_name: 'Pizza Margherita',
                            variant_name: null,
                            modifier_names: [],
                            quantity: 2,
                            previous_unit_price: 50000,
                            unavailable_reason: null,
                            current: {
                                product_id: 1,
                                product_name: 'Pizza Margherita',
                                variant_id: null,
                                variant_name: null,
                                image_url: null,
                                modifiers: [],
                                quantity: 2,
                                unit_price: 58000,
                                line_total: 116000,
                            },
                        },
                        {
                            product_name: 'Pizza Jamur',
                            variant_name: 'Jumbo',
                            modifier_names: ['Keju'],
                            quantity: 1,
                            previous_unit_price: 41000,
                            unavailable_reason:
                                'Stok tidak cukup untuk jumlah ini di cabang pilihanmu.',
                            current: null,
                        },
                    ],
                },
            });
        },
    );

    const newOrder = {
        ...previous,
        order_number: 'PF-NEW-001',
        token: 'new-order-token',
        total: 174000,
        items: [],
    };
    const checkout: Array<{ key: string; items: unknown }> = [];
    await page.route('**/api/v1/orders', (route) => {
        checkout.push({
            key: route.request().headers()['idempotency-key'],
            items: route.request().postDataJSON().items,
        });
        return route.fulfill({
            json: { token: newOrder.token, order: newOrder },
        });
    });
    await page.route(`**/api/v1/orders/${newOrder.token}`, (route) =>
        route.fulfill({ json: { order: newOrder } }),
    );

    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.goto('/orders');
    const reorder = page.getByRole('button', { name: 'Pesan lagi' });
    await expect(
        page.getByRole('link', { name: 'Lihat detail' }),
    ).toHaveAttribute('href', `/orders/${previous.token}`);
    await reorder.press('Enter');
    const preview = page.getByRole('region', { name: 'Tinjau pesanan ulang' });
    await expect(preview.getByRole('alert')).toHaveText(
        'Gagal memeriksa katalog.',
    );
    await preview.getByRole('button', { name: 'Coba lagi' }).click();
    await expect(preview.getByText('Cabang Lama')).toBeVisible();
    await expect(preview.getByText('Cabang Uji')).toBeVisible();
    await expect(preview.getByText(/Harga sekarang.*58\.000/)).toBeVisible();
    await expect(preview.getByText(/Sebelumnya.*50\.000/)).toBeVisible();
    await expect(
        preview.getByText(
            'Stok tidak cukup untuk jumlah ini di cabang pilihanmu.',
        ),
    ).toBeVisible();
    await expect(
        preview.getByText('1 × Pizza Jamur · Jumbo · Keju'),
    ).toBeVisible();
    await expect(
        preview.getByText(/ditambahkan ke 1 item di keranjangmu/),
    ).toBeVisible();
    await preview.getByRole('button', { name: 'Batal' }).press('Escape');
    await expect(preview).toHaveCount(0);
    await expect(reorder).toBeFocused();
    const readCart = () =>
        page.evaluate(() =>
            JSON.parse(localStorage.getItem('pf_cart') ?? '[]'),
        );
    expect(await readCart()).toMatchObject([{ quantity: 1, price: 50000 }]);

    await reorder.click();
    await preview.getByRole('button', { name: 'Batal' }).click();
    expect(await readCart()).toMatchObject([{ quantity: 1, price: 50000 }]);
    await reorder.click();
    await preview
        .getByRole('button', { name: 'Tambahkan ke keranjang' })
        .click();
    await expect(page.getByRole('status')).toHaveText(
        'Item tersedia sudah masuk keranjang.',
    );
    expect(await readCart()).toMatchObject([{ quantity: 3, price: 58000 }]);
    expect(checkout).toHaveLength(0);

    await page.getByRole('link', { name: 'Lihat keranjang' }).click();
    await expect(page).toHaveURL('/checkout');
    expect(checkout).toHaveLength(0);
    await page.getByRole('button', { name: 'Buat pesanan' }).click();
    await expect(page).toHaveURL(`/orders/${newOrder.token}?new=1`);
    expect(checkout).toEqual([
        {
            key: expect.stringMatching(/^[\da-f-]{36}$/i),
            items: [{ product_id: 1, quantity: 3 }],
        },
    ]);
    expect(errors).toEqual([]);
});

test('reorder keeps the cart when its saved branch is no longer active', async ({
    page,
}) => {
    await givenCart(page);
    const previous = await givenHistoryOrder(page);
    await page.route('**/api/v1/branches', (route) =>
        route.fulfill({
            json: {
                branches: [
                    {
                        id: 2,
                        code: 'PF-02',
                        name: 'Cabang Baru',
                        opens_at: '09:00',
                        closes_at: '21:00',
                        is_open: true,
                    },
                ],
            },
        }),
    );
    await page.route('**/api/v1/products?branch_id=1', (route) =>
        route.fulfill({ json: { products: [] } }),
    );

    const previewRequests: string[] = [];
    page.on('request', (request) => {
        if (request.url().includes(`/me/orders/${previous.token}/reorder`))
            previewRequests.push(request.url());
    });

    await page.goto('/orders');
    await page.getByRole('button', { name: 'Pesan lagi' }).click();
    const preview = page.getByRole('region', { name: 'Tinjau pesanan ulang' });
    await expect(preview.getByRole('alert')).toHaveText(
        'Cabang yang tersimpan sudah tidak aktif.',
    );
    await preview.getByRole('link', { name: 'Pilih cabang di menu' }).click();
    await expect(page).toHaveURL('/menu');
    await page.getByRole('button', { name: 'Pilih cabang' }).click();
    await page.getByRole('option', { name: /Cabang Baru/ }).click();
    await expect(
        page.getByRole('button', { name: 'Ya, pindah cabang' }),
    ).toBeVisible();

    const saved = await page.evaluate(() => ({
        branch: localStorage.getItem('pf_branch'),
        cart: JSON.parse(localStorage.getItem('pf_cart') ?? '[]'),
    }));
    expect(saved).toMatchObject({
        branch: '1',
        cart: [{ quantity: 1, price: 50000 }],
    });
    expect(previewRequests).toEqual([]);
});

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
    await page.reload();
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
        last.paymentUrl = 'http://example.test/pay';
        sessionStorage.setItem('pf_last_order', JSON.stringify(last));
    });
    await page.reload();
    await expect(
        page.getByText('Tautan pembayaran belum tersedia.'),
    ).toBeVisible();
    await expect(
        page.getByRole('link', { name: /Bayar sekarang/ }),
    ).toHaveCount(0);

    await page.evaluate(() => {
        const last = JSON.parse(
            sessionStorage.getItem('pf_last_order') ?? '{}',
        );
        last.paymentUrl = 'https://example.test/pay';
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

test('unconfigured payments permit pickup at the counter', async ({ page }) => {
    await givenCart(page);
    const token = 'pickup-counter';
    const order = {
        order_number: 'PF-PICKUP',
        token,
        status: 'queued',
        payment_status: 'unpaid',
        channel: 'takeaway',
        subtotal: 50000,
        delivery_fee: 0,
        total: 50000,
        items: [],
    };
    await page.route('**/api/v1/orders/' + token, (route) =>
        route.fulfill({ json: { order } }),
    );
    await page.route('**/api/v1/orders', (route) =>
        route.fulfill({
            json: {
                order,
                token,
                pay_at_counter: true,
                payment_url: null,
                payment_expires_at: null,
            },
        }),
    );
    await page.goto('/checkout');
    await page.getByLabel('Nama', { exact: true }).fill('Pelanggan Uji');
    await page.getByLabel('Nomor HP').fill('081234567890');
    await page.getByRole('button', { name: 'Buat pesanan' }).click();
    await expect(page.getByText(/ke kasir untuk membayar/)).toBeVisible();
    await expect(
        page.getByRole('button', { name: 'Coba lagi pembayaran' }),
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

test('checkout refreshes a branch that reopens without losing the cart', async ({
    page,
}) => {
    await page.clock.install();
    await givenCart(page);

    let open = false;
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
                        is_open: open,
                        is_closed_all_day: !open,
                        supports_delivery: false,
                    },
                ],
            },
        }),
    );

    await page.goto('/checkout');
    await expect(page.getByText('Cabang tutup hari ini.')).toBeVisible();
    await page.getByLabel('Nama', { exact: true }).fill('Pelanggan Uji');
    await page.getByLabel('Nomor HP').fill('081234567890');
    await expect(
        page.getByRole('button', { name: /^Cabang (sedang )?tutup$/ }),
    ).toBeDisabled();
    open = true;
    await page.clock.fastForward(31_000);
    await expect(
        page.getByRole('button', { name: 'Buat pesanan' }),
    ).toBeEnabled();
    await expect(
        page.getByText('Pizza Margherita', { exact: true }),
    ).toBeVisible();
});

test('home shows the selected branch in both the spotlight and menu', async ({
    page,
}) => {
    await page.route('**/api/v1/branches', (route) =>
        route.fulfill({
            json: {
                branches: [1, 2].map((id) => ({
                    id,
                    name: `Cabang ${id}`,
                    opens_at: '09:00',
                    closes_at: '21:00',
                    is_open: true,
                })),
            },
        }),
    );
    await page.route('**/api/v1/products?*', (route) => {
        const id = new URL(route.request().url()).searchParams.get('branch_id');
        return route.fulfill({
            json: {
                products: [{ id: 1, name: `Pizza ${id}`, base_price: 50000 }],
            },
        });
    });

    await page.goto('/');
    await expect(page.getByText('Pizza 1', { exact: true })).toHaveCount(2);
    await page.getByRole('button', { name: /Cabang 1/ }).click();
    await page.getByRole('option', { name: /Cabang 2/ }).click();
    await expect(page.getByText('Pizza 2', { exact: true })).toHaveCount(2);
    await expect(page.getByText('Pizza 1', { exact: true })).toHaveCount(0);
});
