# End-to-end tests (Playwright)

Full-stack tests for the BelVG CSP Manager, run against one or more **live
PrestaShop 9 installs** with the module installed. They cover what unit tests
can't: BO grid rendering, CSV exports, CSP header injection, the `orderBy` SQL
injection guard, risk scoring + badges, bulk reject (incl. CSRF), and the
high-risk-pending preset.

> ⚠️ These tests **mutate data** (they seed violations and reject candidates).
> Run them against a disposable/staging install, never production.

## Requirements

- Node.js 18+
- A running PS9 store with this module installed, and a BO login.

## Setup

```bash
cd tests/e2e
npm install
npx playwright install chromium
cp targets.example.json targets.json   # then edit it
```

Edit `targets.json` with your store(s). `admin` is the randomized Back-Office
folder name (e.g. `admin1a2b3c`), found in your PrestaShop root:

```json
{
  "email": "admin@example.com",
  "password": "your-bo-password",
  "targets": [
    { "name": "9.1.x", "base": "http://localhost:8091", "admin": "admin1a2b3c" }
  ]
}
```

You can list several targets to test multiple versions in one run. Alternatively,
set the `CSP_E2E_TARGETS` env var to the same JSON (useful in CI); it takes
precedence over `targets.json`.

## Run

```bash
npm test            # headless
npm run test:headed # watch it drive the browser
```

## Notes

- Tests are serial (`workers: 1`) because BO tests share candidate data.
- `targets.json` is git-ignored — keep credentials out of the repo.
- The suite was validated against PrestaShop 9.0.3, 9.1.5, and 9.2.0-beta.1.
