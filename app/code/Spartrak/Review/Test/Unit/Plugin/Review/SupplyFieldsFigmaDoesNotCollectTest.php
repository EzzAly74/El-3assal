<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Review\Test\Unit\Plugin\Review;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Stdlib\StringUtils;
use Magento\Review\Controller\Product\Post;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Spartrak\Review\Plugin\Review\SupplyFieldsFigmaDoesNotCollect;

/**
 * @covers \Spartrak\Review\Plugin\Review\SupplyFieldsFigmaDoesNotCollect
 */
class SupplyFieldsFigmaDoesNotCollectTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $post;

    /**
     * @param array<string, mixed> $post
     * @return array<string, mixed> the post value after the plugin ran
     */
    private function applyPlugin(array $post): array
    {
        $this->post = $post;

        $request = $this->createMock(Http::class);
        $request->method('isPost')->willReturn(true);
        $request->method('getPostValue')->willReturnCallback(
            fn ($key = null, $default = null) => $key === null ? $this->post : ($this->post[$key] ?? $default)
        );
        $request->method('setPostValue')->willReturnCallback(
            function ($key, $value) use ($request) {
                $this->post[$key] = $value;

                return $request;
            }
        );

        $session = $this->createMock(CustomerSession::class);
        $session->method('isLoggedIn')->willReturn(false);

        $plugin = new SupplyFieldsFigmaDoesNotCollect(
            $request,
            $session,
            $this->createMock(CustomerRepositoryInterface::class),
            new StringUtils(),
            $this->createMock(LoggerInterface::class)
        );
        $plugin->beforeExecute($this->createMock(Post::class));

        return $this->post;
    }

    public function testALongCommentIsCutOnAWordBoundaryWithoutFailing(): void
    {
        $detail = str_repeat('كلمة ', 30);

        $title = $this->applyPlugin(['detail' => $detail, 'nickname' => 'Ahmed'])['title'];

        self::assertLessThanOrEqual(60, mb_strlen($title));
        self::assertStringEndsWith('كلمة', $title);
    }

    public function testAStarOnlyPostGetsEmptyTitleAndDetail(): void
    {
        $post = $this->applyPlugin(['detail' => '', 'nickname' => 'Ahmed', 'ratings' => [1 => 4]]);

        self::assertSame('', $post['title']);
        self::assertSame('', $post['detail']);
    }
}
