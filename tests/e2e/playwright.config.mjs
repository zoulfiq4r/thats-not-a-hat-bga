import { fileURLToPath } from 'node:url';
import { defineConfig } from '@playwright/test';

export default defineConfig({
    testDir: '.',
    testMatch: '**/*.spec.mjs',
    outputDir: '.playwright-results',
    fullyParallel: false,
    reporter: 'list',
    use: {
        baseURL: 'http://127.0.0.1:4173',
        browserName: 'chromium',
        headless: true,
    },
    webServer: {
        command: 'node server.mjs',
        cwd: fileURLToPath(new URL('.', import.meta.url)),
        url: 'http://127.0.0.1:4173/tests/e2e/fixtures/index.html',
        reuseExistingServer: false,
        timeout: 10_000,
    },
});
