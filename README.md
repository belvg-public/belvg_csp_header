# BelVG CSP Manager for PrestaShop 9

[![PrestaShop Version](https://img.shields.io/badge/PrestaShop-9.0%2B-blue.svg)](https://www.prestashop.com)
[![PHP Version](https://img.shields.io/badge/PHP-8.1%2B-purple.svg)](https://php.net)
[![License](https://img.shields.io/badge/License-AFL--3.0-green.svg)](https://opensource.org/licenses/AFL-3.0)

**BelVG CSP Manager** is a professional security tool that allows store owners to monitor, build, and enforce a **Content Security Policy (CSP)**. It protects your store against Cross-Site Scripting (XSS), clickjacking, and data injection attacks while helping your store meet security best practices for safe transactions.

> 📌 **Looking for PrestaShop 8?** Use the [`v8.x` branch](https://github.com/belvg-public/belvg_csp_header/tree/v8.x).

---

## ⚠️ IMPORTANT – READ BEFORE USING

> **Enforce Mode will break your frontend without proper configuration.** If a payment gateway, analytics script, or essential resource is not whitelisted, customers cannot complete orders.
>
> **Your security level depends on your policy.** This module provides CSP tools but does not guarantee complete XSS protection. An overly permissive policy (e.g., `'unsafe-inline'`) significantly reduces effectiveness.
>
> **Mandatory testing protocol:**
> 1. Use **Report-Only mode** for 7–14 days
> 2. Monitor violations and approve legitimate resources
> 3. Test checkout flow thoroughly
> 4. Only then enable **Enforce Mode**
>
> *Always test in a staging environment first.*

---

## 🛡️ What is a Content Security Policy (CSP)?

A CSP is a browser security standard that creates a "whitelist" of trusted sources for scripts, styles, images, and other resources. When enabled, the browser will only execute content from domains you've explicitly approved, blocking any malicious or unauthorized code automatically.

**Without CSP:** Browser loads anything → vulnerable to XSS attacks  
**With CSP:** Browser checks whitelist → blocks unapproved resources

---

## 📦 Installation

### Automatic Installation (Recommended)
1. Download the module ZIP file from your BelVG account or GitHub repository
2. In PrestaShop back office, navigate to **Module Manager** → **Upload a module**
3. Drag and drop `belvg_csp_header.zip` or click to select it
4. Click **Configure** after successful installation
5. The module will automatically create all required database tables

### Manual Installation (via FTP)
1. Extract the module ZIP file
2. Upload the `belvg_csp_header` folder to `/modules/` directory on your server
3. In PrestaShop back office, go to **Module Manager** and search for "BelVG CSP Manager"
4. Click **Install** then **Configure**

### Verify Installation
After installation, you should see three new menu items under **Advanced Parameters**:
- CSP Violations
- CSP Candidates
- CSP Whitelisted Rules

---

## ⚙️ Configuration

Navigate to **Module Manager** → **BelVG CSP Manager** → **Configure** to access settings.

| Setting | Options | Recommendation |
|---------|---------|----------------|
| **Enforce Mode** | Disabled (Report-Only) / Enabled | Start with **Report-Only** for 7-14 days, then enable |
| **Nonce Support** | Disabled / Enabled (Experimental) | Enable only if your theme supports the `nonce` attribute |
| **Log retention (days)** | Integer (default `30`, `0` = disabled) | Used by the cleanup command — see [Database Maintenance](#-database-maintenance) |

### What Each Setting Does

**Enforce Mode - Disabled (Report-Only)**
- Violations are logged to the database
- Resources are **NOT blocked** by the browser — on **any** page, including checkout
- Safe for production testing
- Use this to "train" your policy

**Enforce Mode - Enabled**
- Browser actively blocks unapproved resources
- Full security protection active
- ⚠️ Only enable after monitoring violations

**Nonce Support (Experimental)**
- Adds a unique cryptographic `nonce` to `script-src`/`style-src` on each page load (when enabled)
- Required for inline scripts to execute when enabled
- See [Developer Integration](#-developer-integration-nonces-in-smarty) section

**Log retention (days)**
- Number of days violation logs are kept before the cleanup command removes them
- `0` disables automatic cleanup; rules and candidates are never affected

### Context-aware policies

The policy engine tailors the base policy to the request context, and **every context honors the Enforce/Report-Only toggle**:

| Context | Base policy | Mode |
|---------|-------------|------|
| **Front office** | `default-src`/`script-src`/`style-src`/`img-src` + `report-uri`/`report-to` | Follows the Enforce toggle |
| **Checkout** (`order`, `order-confirmation`, `checkout`, common 3rd-party checkouts) | Tighter — adds `connect-src 'self'` and `frame-src 'self'` | Follows the Enforce toggle |
| **Back office** | Broader (PrestaShop admin assets allowed) | Always Report-Only |

Approved rules and any [`actionCspPolicyAlter`](#hooks-provided) contributions are merged into whichever base applies. On top of the merged policy, both a `report-uri` directive and a modern `report-to` directive are emitted (see [Reporting](#reporting)).

Every context also includes a baseline hardening set:

| Directive | Protection |
|-----------|------------|
| `frame-ancestors 'self'` | Clickjacking — restricts who may embed your store in an iframe |
| `object-src 'none'` | Blocks `<object>`/`<embed>` plugin injection |
| `base-uri 'self'` | Blocks `<base>`-tag hijacking (an XSS vector) |

---

## 🔄 How It Works: From Violation to Whitelist

The module automatically learns which resources your store needs. Here's the complete workflow:

```
1. VIOLATION OCCURS
   ↓
   Browser attempts to load a script from "https://cdn.example.com/widget.js"
   ↓
   Not in whitelist → Blocked (Enforce mode) OR Allowed (Report-Only mode)
   ↓
   Violation report sent to /module/belvg_csp_header/report

2. VIOLATION LOGGED
   ↓
   Appears in "CSP Violations" grid
   ↓
   Similar violations grouped by directive + blocked_uri

3. CANDIDATE GENERATED
   ↓
   Module aggregates violations into "CSP Candidates"
   ↓
   Candidates show frequency (occurrences) and status

4. MERCHANT APPROVES
   ↓
   Click "Approve" on violation OR candidate
   ↓
   Resource added to "CSP Whitelisted Rules"

5. POLICY UPDATED
   ↓
   Cache cleared automatically
   ↓
   Future requests to this resource are ALLOWED
```

---

## 🖥️ Management Dashboards

The module adds three management sections under **Advanced Parameters** in your back office.

### 1. CSP Violations
**Location:** *Advanced Parameters* → *CSP Violations*

**Purpose:** Real-time log of every resource that tried to load but was outside your current policy.

**Columns:**
- Directive (e.g., `script-src`, `style-src`)
- Blocked URI (the resource that was blocked)
- Found On Page (where the violation occurred)
- Hits (occurrence count)
- Last Seen (timestamp)

**Available Actions:**
| Action | Description |
|--------|-------------|
| **Approve** | Add this resource to the whitelist immediately |
| **Delete** | Remove this violation log (does NOT whitelist) |
| **Export CSV** | Download all violations for audit/review |
| **Clear All Logs** | Truncate the violations table |

### 2. CSP Candidates
**Location:** *Advanced Parameters* → *CSP Candidates*

**Purpose:** Intelligently aggregates thousands of individual violations into suggested "Candidate" rules. This prevents duplicate entries and simplifies whitelist management.

**Columns:**
- Directive
- Value (normalized domain or resource)
- Hits (aggregated occurrences)
- **Risk** — a colour-coded score (0–100) estimating how much whitelisting this source would weaken your policy. Higher = more dangerous to approve (e.g. `script-src 'unsafe-inline'` scores highest; an `img-src` host scores low). Sortable, so the riskiest candidates surface first.
- Status (pending / approved / rejected)

**Available Actions:**
| Action | Description |
|--------|-------------|
| **Approve** | Whitelist this resource and automatically clean up related violations |
| **Reject** | Mark as rejected (candidate will remain but won't be suggested again) |
| **Show high-risk pending** | One-click preset: filters to pending candidates with a risk score ≥ 45, sorted by risk. Triage the dangerous ones first. |
| **Reject selected** (bulk) | Reject several candidates at once |

> **Why no "bulk approve"?** By design. Approving a source *weakens* your policy, so it must stay a deliberate, per-item decision — never a "select all" reflex. Only bulk **reject** (which never weakens the policy) is offered.

### 3. CSP Whitelisted Rules
**Location:** *Advanced Parameters* → *CSP Whitelisted Rules*

**Purpose:** Your master list of trusted domains and resources. The policy engine reads this table to build the CSP header.

**Columns:**
- Directive
- Allowed Domain/Resource (e.g., `'self'`, `https://cdn.example.com`)

**Available Actions:**
| Action | Description |
|--------|-------------|
| **Revoke Rule** | Remove from whitelist (candidate reverts to pending status) |
| **Export CSV** | Download whitelist for security audits |

---

## 🔐 Developer Integration: Nonces in Smarty

If **Nonce Support** is enabled in configuration, the module automatically provides a `{$csp_nonce}` variable to Smarty for every page load.

### Why Nonces?
Nonces allow specific inline scripts to execute while maintaining strict CSP policies. Without a nonce, `'unsafe-inline'` would be required (which weakens security).

### Template Update Required

To protect an inline script, add the `nonce` attribute to your `.tpl` files:

```smarty
<script nonce="{$csp_nonce}">
    // This inline script is now trusted and will execute
    console.log("Secure script loaded.");
    
    // Example: Initialize third-party widget
    initPaymentWidget();
</script>
```

### For External Script Tags
External scripts loaded via `<script src="...">` do NOT need nonces if the domain is whitelisted.

### Important Notes
- Every page load generates a **new nonce** (cryptographically random)
- Nonces are **one-time use** per page load
- Enabling nonces **disables caching** for CSP headers (security requirement)

---

## 🗄️ Database Maintenance

Violation logs and candidates can accumulate quickly on high-traffic stores.

### Recommended Retention Periods

| Table | Recommended Retention | Why |
|-------|----------------------|-----|
| `belvg_csp_violation` | 30-60 days | After whitelisting, old violations are unnecessary |
| `belvg_csp_rule_candidate` | Indefinite | Historical data for audit |
| `belvg_csp_rule` | Indefinite | Your master whitelist |

### Manual Cleanup

- **"Clear All Logs"** button in the CSP Violations grid — truncates the violations table.
- **Console command** — prune only *old* logs, keeping recent ones:

```bash
# Uses the "Log retention (days)" setting (default 30)
php bin/console belvg:csp:cleanup

# Override the retention period for this run
php bin/console belvg:csp:cleanup --days=60

# Preview how many rows would be removed, without deleting
php bin/console belvg:csp:cleanup --dry-run
```

The command only touches `belvg_csp_violation` — approved rules and candidates are never removed. If retention is `0`, it does nothing.

### Automated Cleanup (via Cron)

Point a daily system cron at the command:

```bash
# Every day at 02:00 — prune violation logs past the configured retention
0 2 * * * cd /path/to/your/shop && php bin/console belvg:csp:cleanup >/dev/null 2>&1
```

No raw SQL, credentials, or table prefixes to manage — the command reads your configured retention and PrestaShop DB settings.

---

## 🐛 Troubleshooting

| Issue | Possible Cause | Solution |
|-------|---------------|----------|
| **CSP header not appearing in browser** | Another module or .htaccess is setting conflicting headers | Check network response headers in browser DevTools. Disable conflicting modules. |
| **Nonce not working - inline scripts blocked** | `{$csp_nonce}` missing from `<script>` tag OR nonce not enabled in config | Add `nonce="{$csp_nonce}"` to all inline `<script>` tags. Verify "Nonce Support" is enabled. |
| **Too many violation logs (thousands)** | Popular CDN or resource not whitelisted yet | Approve the most frequent violations from the Candidates grid first. |
| **Checkout page broken after enabling Enforce Mode** | Payment gateway or essential script not whitelisted | Immediately disable Enforce Mode. Review violations from checkout pages. Approve all payment-related domains. |
| **CSP headers not cached** | Nonce Support is enabled (intended behavior) | Nonces disable caching for security. Disable nonces if caching is critical. |
| **Violations not appearing in grid** | Report endpoint not accessible | Verify `/module/belvg_csp_header/report` returns HTTP 204. Check server error logs. |

### Debugging Mode

Enable PrestaShop debug mode (`_PS_MODE_DEV_`) to see detailed CSP error logging:

```php
// In config/defines.inc.php
define('_PS_MODE_DEV_', true);
```

---

## 📊 Compatibility & Requirements

| Component | Minimum Version | Recommended Version |
|-----------|----------------|---------------------|
| **PrestaShop** | 9.0.0 | 9.0.0+ |
| **PHP** | 8.1 | 8.2 or 8.3 |
| **MySQL** | 5.7 | 8.0+ |
| **Browser** | Any modern browser with CSP support | Chrome, Firefox, Safari, Edge |

### Version Branches

| Branch | PrestaShop Version | Status |
|--------|-------------------|--------|
| `main` | 9.0.0+ | Active development |
| `v8.x` | 8.0.0 - 8.2.x | Maintenance only |

> **Note for PrestaShop 8 users:** Please use the `v8.x` branch of this module. PHP 7.4 is not supported on any branch.

---

## 🧩 Technical Details for Developers

### Hooks Used

| Hook | Purpose |
|------|---------|
| `actionFrontControllerInitAfter` | Injects CSP headers on front office pages |
| `kernel.response` (Symfony event) | Injects CSP headers on back office responses (HTML documents only) |

### Hooks Provided

The module fires **`actionCspPolicyAlter`** while building the policy, so other modules can contribute CSP sources programmatically (e.g. a payment module declaring its gateway domains):

```php
public function hookActionCspPolicyAlter(array $params): array
{
    // $params = ['directives' => array, 'mode' => 'enforce'|'report', 'context' => 'front'|'checkout'|'admin']
    return [
        'script-src'  => ['https://js.gateway.example'],
        'connect-src' => ['https://api.gateway.example'],
    ];
}
```

Contributions are **additive only** (union-merged) — a listener can add sources but cannot remove them or change the mode, so it can never silently weaken the policy. New directives are created if they don't already exist. Register the hook in your module's `install()` with `$this->registerHook('actionCspPolicyAlter')`.

### Console Commands

```bash
# Prune violation logs older than the configured retention (see Database Maintenance)
php bin/console belvg:csp:cleanup [--days=N] [--dry-run]
```

### Reporting

The module emits **both** reporting mechanisms so every browser is covered:

- `report-uri` (CSP2) — universal support, incl. Firefox/Safari; delivers `application/csp-report` payloads.
- `report-to csp-endpoint` (CSP3) + a `Reporting-Endpoints` header — modern browsers; delivers `application/reports+json` payloads.

Both are received at `/module/belvg_csp_header/report` and parsed by a single dual-format ingestor, so no reports are lost regardless of which mechanism a browser uses.

### Advanced: fine-grained script/style directives

The finer CSP3 directives (`script-src-elem`, `script-src-attr`, `style-src-elem`, `style-src-attr`) are fully supported — approve them like any other rule, or contribute them via `actionCspPolicyAlter`. For example, to block all inline event handlers while still allowing script files, add a rule for `script-src-attr` with value `'none'`. These are **not** part of the default policy on purpose; `script-src`/`style-src` cover the common case, and the finer directives *override* them when present.

### Services Available via Symfony Container

```php
$container = PrestaShop\PrestaShop\Adapter\SymfonyContainer::getInstance();

// Get the CSP policy engine
$engine = $container->get('belvg_csp_header.service.csp_policy_engine');

// Clear all CSP caches
$engine->clearCache();

// Get current policy array
$policy = $engine->getPolicy();
```

### Database Tables

| Table | Purpose |
|-------|---------|
| `belvg_csp_violation` | Raw violation reports from browsers |
| `belvg_csp_rule_candidate` | Aggregated, normalized suggestions |
| `belvg_csp_rule` | Approved whitelist rules |

---

## 🧪 Testing

The module ships with two test layers:

- **Unit tests** (PHPUnit) — cover the pure decision logic (risk scoring, URI normalization, report parsing, checkout detection):

  ```bash
  composer install
  vendor/bin/phpunit
  ```

- **End-to-end tests** (Playwright) — drive real PrestaShop 9 installs (Back Office grids, exports, header injection, bulk/preset actions, reporting). See [`tests/e2e/README.md`](tests/e2e/README.md) for setup.

  ```bash
  cd tests/e2e && npm install && npm test
  ```

The suite is validated against PrestaShop 9.0.x, 9.1.x, and 9.2.0-beta.

---

## 📄 License & Credits

- **License:** Academic Free License (AFL-3.0)
- **Developer:** Pavel Novitsky
- **Company:** [BelVG](https://belvg.com)

### Contributing
Issues and pull requests are welcome on [GitHub](https://github.com/belvg-public/belvg_csp_header).

---

## 📧 Support

| Issue Type | Contact Method |
|------------|----------------|
| **Bug reports** | [GitHub Issues](https://github.com/belvg-public/belvg_csp_header/issues) |
| **Feature requests** | [GitHub Issues](https://github.com/belvg-public/belvg_csp_header/issues) |
| **Direct support** | pavel@belvg.com |
| **Commercial inquiries** | https://belvg.com/contact |

### Response Times
- GitHub Issues: 3-4 business days
- Email: 2-3 business days
- Commercial support: Priority SLA available upon request

---

## 📝 Changelog

### v1.1.0 (Current)
- **Risk scoring** for candidates — colour-coded 0–100 score, sortable, with a **"high-risk pending"** triage preset
- **Bulk reject** for candidates (bulk *approve* intentionally omitted — approving must stay deliberate)
- **Baseline hardening** on every context — `frame-ancestors` (clickjacking), `object-src 'none'`, `base-uri 'self'`
- **Dual reporting** — both `report-uri` (CSP2) and `report-to` (CSP3), with a dual-format ingestor so no reports are lost
- **`actionCspPolicyAlter`** hook — other modules can contribute CSP sources programmatically
- **`belvg:csp:cleanup`** console command + configurable log retention
- Checkout now honors the Report-Only/Enforce toggle (previously always enforced)
- Hardened admin grids against `orderBy` SQL injection; refined checkout-context detection
- Unit (PHPUnit) and end-to-end (Playwright) test suites

### v1.0.0
- Initial release for PrestaShop 9.0+
- CSP violation reporting and logging
- Rule candidate aggregation
- Admin grids for violations, candidates, and rules
- Nonce support for inline scripts
- CSV export functionality
- Context-aware policies (admin, checkout, front)
- Report-Only and Enforce modes

---

## 🔮 Todo (Planned for Future Releases)

The following features are planned:

| Feature | Description |
|---------|-------------|
| **Predefined presets** | One-click whitelists for popular payment gateways (Stripe, PayPal, Braintree), shipping carriers, and marketing tools (GTM, Meta Pixel, Google Analytics). *Note: payment/analytics modules can already self-declare their sources via the [`actionCspPolicyAlter`](#hooks-provided) hook.* |

> ✅ **Recently shipped:** checkout-isolated policy, the `actionCspPolicyAlter` extensibility hook, risk scoring, bulk reject, and modern `report-to` reporting are all now included — see the Changelog.
>
> 💡 **Have a suggestion?** Open an issue on [GitHub](https://github.com/belvg-public/belvg_csp_header/issues) or contact us.

**Built with ❤️ by BelVG**  
