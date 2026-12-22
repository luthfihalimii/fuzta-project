import { expect, test } from '@playwright/test';
import { authFile } from './helpers';

test.use({ storageState: authFile('kitchen') });

test('busy kitchen keeps the three queues, notes and controls accessible', async ({
    page,
}) => {
    const orders = [
        'queued',
        'accepted',
        'preparing',
        'ready',
        ...Array<string>(12).fill('queued'),
    ].map((status, id) => ({
        id,
        status,
        order_number: 'PF-PF-01-20261218-' + String(id + 1).padStart(4, '0'),
        created_at: new Date(
            Date.now() - (id === 0 ? 90 : 2) * 60000,
        ).toISOString(),
        channel: 'dine_in',
        table_number: '03',
        note: 'Pisahkan saus',
        items: [
            {
                id,
                product_name: 'Pizza Margherita',
                quantity: 2,
                variant_name: 'Besar',
                modifiers: [{ modifier_name: 'Extra Cheese' }],
                note: 'Tanpa bawang',
            },
        ],
    }));
    await page.route('**/kitchen/orders?*', (route) =>
        route.fulfill({ json: { orders } }),
    );
    await page.goto('/kitchen');
    await expect(page.locator('article')).toHaveCount(orders.length);
    const first = page.locator('article').first();
    for (const text of [
        'Terlambat',
        'Tanpa bawang',
        'Pisahkan saus',
        'Extra Cheese',
    ])
        await expect(first).toContainText(text);
    for (const label of ['Baru', 'Dimasak', 'Siap'])
        await expect(
            page.getByRole('region', { name: label, exact: true }),
        ).toBeInViewport();
    await page.getByRole('button', { name: 'Matikan suara' }).click();
    await expect(
        page.getByRole('button', { name: 'Nyalakan suara' }),
    ).toHaveAttribute('aria-pressed', 'false');
    await page
        .getByRole('button', { name: 'Layar penuh', exact: true })
        .click();
    await expect(
        page.getByRole('button', { name: 'Keluar layar penuh' }),
    ).toHaveAttribute('aria-pressed', 'true');
    await page.getByRole('button', { name: 'Keluar layar penuh' }).click();
    await page.getByRole('button', { name: 'Menu dapur' }).click();
    await expect(
        page.getByRole('link', { name: 'Terima barang' }),
    ).toBeVisible();
    await page.keyboard.press('Escape');
    await page.setViewportSize({ width: 375, height: 810 });
    await page.getByRole('button', { name: 'Siap 1', exact: true }).click();
    await expect(
        page.getByRole('button', { name: 'Selesaikan' }),
    ).toBeInViewport();
    expect(
        await page
            .locator('.kitchen')
            .evaluate((el) => el.scrollWidth <= el.clientWidth),
    ).toBe(true);
});

test('failed status update leaves ticket available for retry', async ({
    page,
}) => {
    await page.route('**/kitchen/orders?*', (route) =>
        route.fulfill({
            json: {
                orders: [
                    {
                        id: 1,
                        order_number: 'PF-001',
                        channel: 'takeaway',
                        created_at: null,
                        status: 'queued',
                        items: [],
                    },
                ],
            },
        }),
    );
    await page.route('**/kitchen/orders/1/status', (route) =>
        route.fulfill({ status: 422, json: { message: 'Perubahan ditolak' } }),
    );
    await page.goto('/kitchen');
    const button = page.getByRole('button', { name: 'Terima pesanan' });
    await button.click();
    await expect(page.getByRole('alert')).toContainText('Perubahan ditolak');
    await expect(button).toBeEnabled();
});

test('kitchen warns offline and refreshes after reconnection', async ({
    page,
    context,
}) => {
    await page.route('**/kitchen/orders?*', (route) =>
        route.fulfill({ json: { orders: [] } }),
    );
    await page.goto('/kitchen');
    await page.getByRole('button', { name: 'Menu dapur' }).click();
    await page.getByRole('button', { name: 'Uji suara pesanan' }).click();
    await expect(
        page.getByText(/periksa volume perangkat|Izinkan suara/i),
    ).toBeVisible();
    await context.setOffline(true);
    await expect(page.getByText(/Internet terputus/)).toBeVisible();
    const sync = page.waitForResponse((r) =>
        r.url().includes('/kitchen/orders?'),
    );
    await context.setOffline(false);
    await sync;
    await expect(page.getByText(/Internet terputus/)).toBeHidden();
});
