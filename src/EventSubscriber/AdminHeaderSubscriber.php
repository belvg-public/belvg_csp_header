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

use Belvg\CspHeader\Service\CspHeaderBuilder;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminHeaderSubscriber implements EventSubscriberInterface
{
    private CspHeaderBuilder $builder;

    public function __construct(CspHeaderBuilder $builder)
    {
        $this->builder = $builder;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::RESPONSE => ['onKernelResponse', -10],
        ];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMasterRequest()) {
            return;
        }

        $csp = $this->builder->build();

        $response = $event->getResponse();
        $response->headers->set($csp['name'], $csp['content']);

        $reportUri = \Context::getContext()->link->getModuleLink('belvg_csp_header', 'report');
        $response->headers->set('Reporting-Endpoints', 'csp-endpoint="' . $reportUri . '"');
    }
}
