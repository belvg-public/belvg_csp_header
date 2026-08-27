<?php
/**
 * BelVG CSP Manager
 *
 * @author    Pavel Novitsky <pavel@belvg.com>
 * @copyright Since 2026 BelVG
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

declare(strict_types=1);

namespace Belvg\CspHeader\Tests\Unit;

use Belvg\CspHeader\Service\ContextResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ContextResolverTest extends TestCase
{
    private ContextResolver $resolver;

    protected function setUp(): void
    {
        \Context::reset();
        // Default: a non-checkout controller, so the REQUEST_URI regex decides.
        \Context::getContext()->controller = (object) ['php_self' => 'index'];
        $this->resolver = new ContextResolver();
        unset($_SERVER['REQUEST_URI']);
    }

    public function testCheckoutDetectedByControllerPhpSelf(): void
    {
        \Context::getContext()->controller = (object) ['php_self' => 'order'];
        $_SERVER['REQUEST_URI'] = '/some-non-matching-path';

        self::assertTrue($this->resolver->isCheckout());
    }

    /**
     * The REQUEST_URI branch must match checkout paths by segment only, ignore
     * the query string, and never over-match substrings like "reorder".
     */
    #[DataProvider('uriProvider')]
    public function testCheckoutDetectedByUri(string $uri, bool $expected): void
    {
        \Context::getContext()->controller = (object) ['php_self' => 'index'];
        $_SERVER['REQUEST_URI'] = $uri;

        self::assertSame($expected, $this->resolver->isCheckout(), $uri);
    }

    public static function uriProvider(): array
    {
        return [
            // genuine checkout paths
            '/order' => ['/order', true],
            '/order/ trailing' => ['/order/', true],
            '/en/order localized' => ['/en/order', true],
            '/checkout' => ['/checkout', true],
            '/quickcheckout/step' => ['/quickcheckout/step', true],

            // must NOT over-match substrings (the fixed bug)
            '/reorder' => ['/reorder', false],
            '/border-collie' => ['/border-collie', false],
            '/2-women-clothes' => ['/2-women-clothes', false],

            // query string must be ignored, not matched
            'home with ?redirect=order' => ['/?redirect=order', false],
            'index.php?controller=order' => ['/index.php?controller=order', false],

            // plain pages
            'homepage' => ['/', false],
        ];
    }
}
