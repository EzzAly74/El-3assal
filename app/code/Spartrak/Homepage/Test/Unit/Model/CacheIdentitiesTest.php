<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Homepage\Test\Unit\Model;

use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\TestCase;
use Spartrak\Homepage\Model\Banner;
use Spartrak\Homepage\Model\Section;

/**
 * The property that makes dashboard edits show without a cache:flush: the
 * tags a model save cleans from the APPLICATION cache (getCacheTags(), used
 * by AbstractModel::cleanModelCache) must be among the identities pages and
 * blocks are tagged with. Built on the real models, not mocks.
 *
 * @covers \Spartrak\Homepage\Model\Section
 * @covers \Spartrak\Homepage\Model\Banner
 */
class CacheIdentitiesTest extends TestCase
{
    private ObjectManager $objectManager;

    protected function setUp(): void
    {
        $this->objectManager = new ObjectManager($this);
    }

    public function testASectionSaveCleansATagItsOwnIdentitiesCarry(): void
    {
        /** @var Section $section */
        $section = $this->objectManager->getObject(Section::class);
        $section->setId(5);

        self::assertSame(['spartrak_homepage_section', 'spartrak_homepage_section_5'], $section->getIdentities());
        self::assertSame([], array_diff((array) $section->getCacheTags(), $section->getIdentities()));
    }

    public function testABannerSaveCleansItsOwnTagAndReachesItsSection(): void
    {
        /** @var Banner $banner */
        $banner = $this->objectManager->getObject(Banner::class);
        $banner->setId(7);
        $banner->setData('section_id', 3);

        self::assertSame(
            ['spartrak_homepage_banner', 'spartrak_homepage_banner_7', 'spartrak_homepage_section_3'],
            $banner->getIdentities()
        );
        self::assertSame([], array_diff((array) $banner->getCacheTags(), $banner->getIdentities()));
    }
}
