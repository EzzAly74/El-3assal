<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Review\Test\Unit\Plugin\Review;

use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Review\Model\Review;
use PHPUnit\Framework\TestCase;
use Spartrak\Review\Plugin\Review\AllowRatingOnlyReview;

/**
 * Runs the REAL core `Review::validate()` and feeds its verdict through the
 * plugin, exactly as the interceptor would — so a change in core's rules shows
 * up here rather than as a 500 on the storefront.
 *
 * @covers \Spartrak\Review\Plugin\Review\AllowRatingOnlyReview
 */
class AllowRatingOnlyReviewTest extends TestCase
{
    private AllowRatingOnlyReview $plugin;

    public static function setUpBeforeClass(): void
    {
        // Generated factories do not exist outside a compiled instance.
        foreach ([
            'Magento\Review\Model\ResourceModel\Review\Product\CollectionFactory',
            'Magento\Review\Model\ResourceModel\Review\Status\CollectionFactory',
            'Magento\Review\Model\ResourceModel\Review\Summary\CollectionFactory',
            'Magento\Review\Model\Review\SummaryFactory',
        ] as $factory) {
            if (!class_exists($factory)) {
                $pos = strrpos($factory, '\\');
                eval('namespace ' . substr($factory, 0, $pos) . '; class ' . substr($factory, $pos + 1)
                    . ' { public function create(array $data = []) { return null; } }');
            }
        }
    }

    protected function setUp(): void
    {
        $this->plugin = new AllowRatingOnlyReview();
    }

    private function review(array $data): Review
    {
        /** @var Review $review */
        $review = (new ObjectManager($this))->getObject(Review::class);
        $review->setData($data);

        return $review;
    }

    private function validate(array $data)
    {
        $review = $this->review($data);

        return $this->plugin->afterValidate($review, $review->validate());
    }

    public function testCoreRefusesAStarOnlyReviewOnItsOwn(): void
    {
        $review = $this->review(['nickname' => 'Ahmed', 'title' => '', 'detail' => '', 'ratings' => [1 => 4]]);

        self::assertIsArray($review->validate(), 'Core rejects a review without a comment.');
    }

    public function testStarOnlyReviewIsAccepted(): void
    {
        self::assertTrue(
            $this->validate(['nickname' => 'Ahmed', 'title' => '', 'detail' => '', 'ratings' => [1 => 4]])
        );
    }

    public function testStarOnlyReviewStillNeedsANickname(): void
    {
        $result = $this->validate(['nickname' => '', 'title' => '', 'detail' => '', 'ratings' => [1 => 4]]);

        self::assertIsArray($result);
        self::assertCount(1, $result);
    }

    public function testNoStarAndNoCommentIsStillRefused(): void
    {
        self::assertIsArray($this->validate(['nickname' => 'Ahmed', 'title' => '', 'detail' => '', 'ratings' => []]));
        self::assertIsArray($this->validate(['nickname' => 'Ahmed', 'title' => '', 'detail' => '   ']));
    }

    public function testAZeroOptionIdIsNotAStar(): void
    {
        self::assertIsArray(
            $this->validate(['nickname' => 'Ahmed', 'title' => '', 'detail' => '', 'ratings' => [1 => '0']])
        );
    }

    public function testAReviewWithACommentKeepsCoresVerdict(): void
    {
        self::assertTrue(
            $this->validate(['nickname' => 'Ahmed', 'title' => 'ممتاز', 'detail' => 'ممتاز', 'ratings' => [1 => 5]])
        );
        // A comment but no derived title: core's own refusal stands.
        self::assertIsArray(
            $this->validate(['nickname' => 'Ahmed', 'title' => '', 'detail' => 'ممتاز', 'ratings' => [1 => 5]])
        );
    }
}
