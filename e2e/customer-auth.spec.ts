import { expect, test } from '@playwright/test';

test('registration sends the required email and displays Laravel field errors', async ({
    page,
}) => {
    const registrations: unknown[] = [];
    await page.route('**/api/v1/auth/register', async (route) => {
        registrations.push(route.request().postDataJSON());

        if (registrations.length === 1) {
            await route.fulfill({
                status: 422,
                json: {
                    message: 'Email sudah terdaftar.',
                    errors: { email: ['Email sudah terdaftar.'] },
                },
            });
            return;
        }

        await route.fulfill({
            status: 201,
            json: {
                customer: {
                    id: 1,
                    name: 'Budi Santoso',
                    phone: '081234567890',
                },
                token: 'fixture-session',
                expires_at: '2099-01-01T00:00:00Z',
            },
        });
    });

    await page.goto('/register?redirect=/menu');
    await page.getByLabel('Nama lengkap').fill('Budi Santoso');
    const email = page.getByLabel('Email', { exact: true });
    await email.fill('budi@example.test');
    await page.getByLabel('Nomor HP').fill('081234567890');
    await page.locator('#password').fill('passwordbaru123');
    await page.getByLabel('Ulangi kata sandi').fill('passwordbaru123');
    const register = page.getByRole('button', { name: 'Daftar', exact: true });
    await register.click();
    await expect(email).toHaveAccessibleDescription(/Email sudah terdaftar/);

    await email.fill('budi-baru@example.test');
    await register.click();
    await expect(page).toHaveURL(/\/menu$/);
    expect(registrations).toEqual([
        {
            name: 'Budi Santoso',
            email: 'budi@example.test',
            phone: '081234567890',
            password: 'passwordbaru123',
        },
        {
            name: 'Budi Santoso',
            email: 'budi-baru@example.test',
            phone: '081234567890',
            password: 'passwordbaru123',
        },
    ]);
});

test('password reset recovers from an invalid code and returns to login', async ({
    page,
}) => {
    const recoveryEmail = '"budi.team"@example.test';
    const requested: string[] = [];
    await page.route('**/api/v1/branches', (route) =>
        route.fulfill({
            json: {
                branches: [
                    {
                        id: 1,
                        code: 'PF-01',
                        name: 'Cabang Uji',
                        phone: '081234567890',
                        is_open: true,
                    },
                ],
            },
        }),
    );
    await page.route('**/api/v1/auth/forgot-password', (route) => {
        requested.push(route.request().postDataJSON().email);
        if (requested.length === 3) {
            return route.fulfill({
                status: 429,
                json: { message: 'Too Many Attempts.' },
            });
        }
        return route.fulfill({
            status: 202,
            json: {
                message: 'Jika email terdaftar, kode reset sudah dikirim.',
            },
        });
    });
    await page.route('**/api/v1/auth/reset-password', (route) => {
        const body = route.request().postDataJSON();
        expect(body).toMatchObject({
            email: recoveryEmail,
            password: 'passwordbaru123',
            password_confirmation: 'passwordbaru123',
        });

        if (body.code === '000001') {
            const message = 'Kode reset tidak valid atau sudah kedaluwarsa.';
            return route.fulfill({
                status: 422,
                json: { message, errors: { code: [message] } },
            });
        }

        expect(body.code).toBe('012345');
        return route.fulfill({
            json: {
                message: 'Password berhasil diubah. Silakan masuk kembali.',
            },
        });
    });

    await page.goto('/login?redirect=/orders');
    await page.getByRole('link', { name: 'Lupa kata sandi?' }).click();
    await expect(
        page.getByRole('link', { name: /Cabang Uji/ }),
    ).toHaveAttribute('href', 'tel:081234567890');
    await page.getByLabel('Email', { exact: true }).fill('budi@example.test');
    await page.getByRole('button', { name: 'Kirim kode', exact: true }).click();
    await expect(page.getByRole('status')).toHaveText(
        'Jika email terdaftar, kode reset sudah dikirim.',
    );
    await page.getByRole('button', { name: 'Ganti email' }).click();
    await page.getByLabel('Email', { exact: true }).fill(recoveryEmail);
    await page.getByRole('button', { name: 'Kirim kode', exact: true }).click();
    await page.getByRole('button', { name: 'Kirim ulang kode' }).click();
    await expect(page.getByRole('alert')).toHaveText(
        /Terlalu banyak percobaan/,
    );
    expect(requested).toEqual([
        'budi@example.test',
        recoveryEmail,
        recoveryEmail,
    ]);

    const code = page.getByLabel('Kode reset');
    await code.fill('000001');
    await page
        .getByLabel('Kata sandi baru', { exact: true })
        .fill('passwordbaru123');
    await page.getByLabel('Ulangi kata sandi baru').fill('passwordbaru123');
    const reset = page.getByRole('button', { name: 'Ubah kata sandi' });
    await reset.click();
    await expect(code).toHaveAccessibleDescription(
        'Kode reset tidak valid atau sudah kedaluwarsa.',
    );

    await code.fill('012345');
    await reset.click();
    await expect(page.getByRole('heading', { name: 'Masuk' })).toBeVisible();
    await expect(page.getByRole('status')).toHaveText(
        'Kata sandi berhasil diubah. Silakan masuk kembali.',
    );
    await expect(page).toHaveURL(/redirect=\/orders|redirect=%2Forders/);
    expect(
        await page.evaluate(() =>
            JSON.stringify([
                Object.entries(localStorage),
                Object.entries(sessionStorage),
            ]),
        ),
    ).not.toMatch(/012345|passwordbaru123/);
});
