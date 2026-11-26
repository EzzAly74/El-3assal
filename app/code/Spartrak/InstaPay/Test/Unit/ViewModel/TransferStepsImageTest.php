<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\InstaPay\Test\Unit\ViewModel;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Model\Order;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Spartrak\InstaPay\Model\Config;
use Spartrak\InstaPay\Model\ProofStorage;
use Spartrak\InstaPay\ViewModel\Transfer;

/**
 * @covers \Spartrak\InstaPay\ViewModel\Transfer::getStepsImage
 */
class TransferStepsImageTest extends TestCase
{
    private function viewModel(string $stored, bool $exists, string $bytes = ''): Transfer
    {
        $order = $this->createMock(Order::class);
        $order->method('getId')->willReturn(10);
        $order->method('getStoreId')->willReturn(2);

        $session = $this->createMock(CheckoutSession::class);
        $session->method('getLastRealOrder')->willReturn($order);
        $session->method('getQuote')->willReturn($this->createMock(Quote::class));

        $config = $this->createMock(Config::class);
        $config->method('getStepsImage')->with(2)->willReturn($stored);
        $config->method('getStepsImageAlt')->willReturn('steps');

        $media = $this->createMock(ReadInterface::class);
        $media->method('isFile')->willReturn($exists);
        $media->method('readFile')->willReturn($bytes);

        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('getDirectoryRead')->willReturn($media);

        $store = $this->createMock(Store::class);
        $store->method('getBaseUrl')->willReturn('https://shop.test/media/');

        $stores = $this->createMock(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);

        return new Transfer($session, $config, $this->createMock(ProofStorage::class), $stores, $filesystem);
    }

    public function testNothingUploadedMeansNoLink(): void
    {
        self::assertNull($this->viewModel('', true)->getStepsImage());
    }

    public function testAMissingFileMeansNoLink(): void
    {
        self::assertNull($this->viewModel('stores/2/steps.jpg', false)->getStepsImage());
    }

    public function testATraversalPathIsRefused(): void
    {
        self::assertNull($this->viewModel('../../app/etc/env.php', true, 'x')->getStepsImage());
    }

    public function testAnUploadedImageCarriesItsUrlAndRealSize(): void
    {
        $bytes = (string) file_get_contents(__DIR__ . '/../../../view/frontend/web/images/steps-banner.jpg');

        self::assertSame(
            [
                'url' => 'https://shop.test/media/spartrak/instapay/stores/2/steps.jpg',
                'alt' => 'steps',
                'width' => 266,
                'height' => 328,
            ],
            $this->viewModel('stores/2/steps.jpg', true, $bytes)->getStepsImage()
        );
    }
}
