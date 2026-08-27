// @ts-check
const { defineConfig } = require('@playwright/test');

module.exports = defineConfig({
  testDir: '.',
  timeout: 60000,
  expect: { timeout: 10000 },
  fullyParallel: false,
  workers: 1, // the BO tests mutate shared candidate data, so keep them serial
  reporter: [['list']],
  use: {
    ignoreHTTPSErrors: true,
    actionTimeout: 15000,
  },
});
