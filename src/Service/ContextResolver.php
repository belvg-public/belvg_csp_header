<?php
/**
 * BelVG CSP Manager
 *
 * @author    Pavel Novitsky <pavel@belvg.com>
 * @copyright Since 2026 BelVG
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

declare(strict_types=1);

namespace Belvg\CspHeader\Service;

if (!defined('_PS_VERSION_')) {
    exit;
}

class ContextResolver
{
    public const CONTEXT_ADMIN = 'admin';
    public const CONTEXT_CHECKOUT = 'checkout';
    public const CONTEXT_FRONT = 'front';

    /**
     * Central manager for backward compatibility if needed.
     */
    public function getContext(): string
    {
        if ($this->isAdmin()) {
            return self::CONTEXT_ADMIN;
        }

        if ($this->isCheckout()) {
            return self::CONTEXT_CHECKOUT;
        }

        return self::CONTEXT_FRONT;
    }

    /**
     * Detects if the current request is within the Back Office.
     */
    public function isAdmin(): bool
    {
        $context = \Context::getContext();

        return defined('_PS_ADMIN_DIR_') || $context->controller instanceof \AdminController;
    }

    /**
     * Detects if the current request is a core or 3rd-party checkout page.
     */
    public function isCheckout(): bool
    {
        $context = \Context::getContext();

        if (isset($context->controller->php_self)) {
            if (in_array($context->controller->php_self, ['order', 'order-confirmation', 'checkout'])) {
                return true;
            }
        }

        // 3rd-party modules: match on path segments only, never the query string,
        // and anchor the tokens so unrelated URLs (e.g. /reorder, ?x=order) don't
        // wrongly inherit the checkout policy.
        $path = strtok($_SERVER['REQUEST_URI'] ?? '', '?') ?: '';
        $checkoutPatterns = '~(^|/)(checkout|order|order-opc|steasycheckout|supercheckout|quickcheckout)(/|$)~i';

        return (bool) preg_match($checkoutPatterns, $path);
    }
}
