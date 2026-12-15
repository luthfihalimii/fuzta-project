import { defineConfig, devices } from '@playwright/test';

const baseURL = 'http://127.0.0.1:4173';

export default defineConfig({
    testDir: './e2e',
    testMatch: ['customer-checkout.spec.ts', 'customer-auth.spec.ts'],
    outputDir: 'test-results/customer',
    use: { baseURL, trace: 'retain-on-failure' },
    projects: [
        { name: 'desktop', use: devices['Desktop Chrome'] },
        {
            name: 'mobile',
            use: { ...devices['Pixel 7'], defaultBrowserType: 'chromium' },
        },
    ],
    webServer: {
        command:
            'npm --prefix frontend run dev -- --host 127.0.0.1 --port 4173 --strictPort',
        url: baseURL,
        env: { VITE_API_URL: '/api/v1', VITE_USE_MOCK: 'false' },
    },
});
