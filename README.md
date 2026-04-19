# BelVG CSP Manager for PrestaShop 8

[![PrestaShop Version](https://img.shields.io/badge/PrestaShop-8.0%2B-blue.svg)](https://www.prestashop.com)
[![PHP Version](https://img.shields.io/badge/PHP-7.4%2B-purple.svg)](https://php.net)
[![License](https://img.shields.io/badge/License-AFL--3.0-green.svg)](https://opensource.org/licenses/AFL-3.0)

**BelVG CSP Manager** is a professional security tool that allows store owners to monitor, build, and enforce a **Content Security Policy (CSP)**. It protects your store against Cross-Site Scripting (XSS), clickjacking, and data injection attacks while helping your store meet security best practices for safe transactions.

> 📌 **Looking for PrestaShop 9?** Use the [`main` branch](https://github.com/belvg-public/belvg_csp_header/tree/main).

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

### What Each Setting Does

**Enforce Mode - Disabled (Report-Only)**
- Violations are logged to the database
- Resources are **NOT blocked** by the browser
- Safe for production testing
- Use this to "train" your policy

**Enforce Mode - Enabled**
- Browser actively blocks unapproved resources
- Full security protection active
- ⚠️ Only enable after monitoring violations

**Nonce Support (Experimental)**
- Adds a unique cryptographic code (`nonce`) to every request
- Required for inline scripts to execute when enabled
- See [Developer Integration](#-developer-integration-nonces-in-smarty) section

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
- Status (pending / approved / rejected)

**Available Actions:**
| Action | Description |
|--------|-------------|
| **Approve** | Whitelist this resource and automatically clean up related violations |
| **Reject** | Mark as rejected (candidate will remain but won't be suggested again) |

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

Use the **"Clear All Logs"** button in the CSP Violations grid to truncate the table.

### Automated Cleanup (via Cron)

For busy stores, set up a cron job to clean old violations automatically:

```bash
# Delete violations older than 30 days
0 2 * * * mysql -u username -p database_name -e "DELETE FROM ps_belvg_csp_violation WHERE updated_at < DATE_SUB(NOW(), INTERVAL 30 DAY);"
```

Replace `ps_` with your actual database prefix.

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
| **PrestaShop** | 8.0.0 | 8.1.x or 8.2.x |
| **PHP** | 7.4 | 8.0 or 8.1 |
| **MySQL** | 5.7 | 8.0+ |
| **Browser** | Any modern browser with CSP support | Chrome, Firefox, Safari, Edge |

### Version Branches

| Branch | PrestaShop Version | Status |
|--------|-------------------|--------|
| `main` | 9.0.0+ | Active development |
| `v8.x` | 8.0.0 - 8.2.x | Maintenance only |

> **Note for PrestaShop 9 users:** Please use the [`main` branch](https://github.com/belvg-public/belvg_csp_header/tree/main) of this module.

---

## 🧩 Technical Details for Developers

### Hooks Used

| Hook | Purpose |
|------|---------|
| `actionFrontControllerInitAfter` | Injects CSP headers on front office pages |
| `kernel.response` (Symfony event) | Injects CSP headers on back office |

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

### v1.0.0 (Current)
- Initial release for PrestaShop 8.0+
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
| **Checkout-isolated rules** | Apply stricter CSP rules specifically on checkout pages for maximum payment security |
| **Predefined presets** | One-click whitelists for popular payment gateways (Stripe, PayPal, Braintree), shipping carriers, and marketing tools (GTM, Meta Pixel, Google Analytics) |
| **Extensibility hooks** | `actionCspPolicyAlter` hook to allow other modules to modify the CSP policy programmatically |

> 💡 **Have a suggestion?** Open an issue on [GitHub](https://github.com/belvg-public/belvg_csp_header/issues) or contact us.

**Built with ❤️ by BelVG**