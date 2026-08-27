<?php
/**
 * BelVG CSP Manager
 *
 * @author    Pavel Novitsky <pavel@belvg.com>
 * @copyright Since 2026 BelVG
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

declare(strict_types=1);

namespace Belvg\CspHeader\EventSubscriber;

use Belvg\CspHeader\Service\ContextResolver;
use Belvg\CspHeader\Service\CspHeaderBuilder;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Emits CSP headers on Back Office (Symfony) responses. Front-office pages are
 * handled by the legacy actionFrontControllerInitAfter hook, so this subscriber
 * is deliberately scoped to admin requests to avoid emitting the header twice.
 */
class AdminHeaderSubscriber implements EventSubscriberInterface
{
    private CspHeaderBuilder $builder;
    private ContextResolver $contextResolver;

    public function __construct(CspHeaderBuilder $builder, ContextResolver $contextResolver)
    {
        $this->builder = $builder;
        $this->contextResolver = $contextResolver;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::RESPONSE => ['onKernelResponse', -10],
        ];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        if (!$this->contextResolver->isAdmin()) {
            return;
        }

        $response = $event->getResponse();

        // CSP only governs document loads. Skip CSV exports, JSON/AJAX payloads,
        // binary downloads, etc. — the header would be dead weight there.
        if (strpos((string) $response->headers->get('Content-Type'), 'text/html') === false) {
            return;
        }

        foreach ($this->builder->getHeaders() as $name => $value) {
            $response->headers->set($name, $value);
        }
    }
}
