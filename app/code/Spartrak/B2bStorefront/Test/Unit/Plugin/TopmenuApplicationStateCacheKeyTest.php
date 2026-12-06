<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Test\Unit\Plugin;

use Magento\Framework\App\Http\Context as HttpContext;
use Magento\Theme\Block\Html\Topmenu;
use PHPUnit\Framework\TestCase;
use Spartrak\B2bStorefront\Plugin\ApplicationStateContext;
use Spartrak\B2bStorefront\Plugin\TopmenuApplicationStateCacheKey;

/**
 * The mobile drawer's block cache must not serve a submitted applicant's
 * "no Join button" to a guest, or the reverse.
 */
class TopmenuApplicationStateCacheKeyTest extends TestCase
{
    private function plugin(bool $submitted): TopmenuApplicationStateCacheKey
    {
        $context = $this->createMock(HttpContext::class);
        $context->method('getValue')->with(ApplicationStateContext::CONTEXT_KEY)->willReturn($submitted);

        return new TopmenuApplicationStateCacheKey($context);
    }

    private function menu(bool $optedIn): Topmenu
    {
        $menu = (new \ReflectionClass(Topmenu::class))->newInstanceWithoutConstructor();
        $menu->setData('vary_by_b2b_application_state', $optedIn);

        return $menu;
    }

    public function testTheDrawerKeyDiffersBetweenTheTwoStates(): void
    {
        $base = ['BLOCK_TPL', 'default'];

        $guest = $this->plugin(false)->afterGetCacheKeyInfo($this->menu(true), $base);
        $submitted = $this->plugin(true)->afterGetCacheKeyInfo($this->menu(true), $base);

        self::assertNotSame($guest, $submitted);
    }

    public function testAMenuThatDidNotOptInKeepsItsKey(): void
    {
        $base = ['BLOCK_TPL', 'default'];

        self::assertSame($base, $this->plugin(true)->afterGetCacheKeyInfo($this->menu(false), $base));
    }
}
