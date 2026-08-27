// Loads the PrestaShop environments to run the E2E suite against.
//
// Resolution order:
//   1. CSP_E2E_TARGETS env var (JSON string) — handy for CI.
//   2. tests/e2e/targets.json (git-ignored) — local dev.
// See targets.example.json and README.md.

const fs = require('fs');
const path = require('path');

function loadConfig() {
  if (process.env.CSP_E2E_TARGETS) {
    return JSON.parse(process.env.CSP_E2E_TARGETS);
  }
  const local = path.join(__dirname, 'targets.json');
  if (fs.existsSync(local)) {
    return JSON.parse(fs.readFileSync(local, 'utf8'));
  }
  throw new Error(
    'No E2E targets configured.\n' +
      'Copy tests/e2e/targets.example.json to tests/e2e/targets.json and set your ' +
      'store base URL(s), BO admin folder(s) and credentials.\n' +
      'See tests/e2e/README.md.'
  );
}

const config = loadConfig();

if (!Array.isArray(config.targets) || config.targets.length === 0) {
  throw new Error('E2E config must define a non-empty "targets" array.');
}

module.exports = {
  ENVS: config.targets,
  EMAIL: config.email,
  PASSWORD: config.password,
};
