import { defineConfig, devices } from '@playwright/test';

// SITE aponta para onde testar. Sem ele, vale a producao: a suite so le e clica, nao envia nada.
export default defineConfig({
  testDir: '.',
  timeout: 60_000,
  workers: 1,
  reporter: [['list']],
  use: { baseURL: process.env.SITE || 'https://linknetbandalarga.net', ignoreHTTPSErrors: true },
  projects: [
    { name: 'PC', use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 } } },
    { name: 'iPhone', use: { ...devices['iPhone 13'] } },
    { name: 'Android', use: { ...devices['Pixel 7'] } },
  ],
});
