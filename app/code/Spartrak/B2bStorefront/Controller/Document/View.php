<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Controller\Document;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Psr\Log\LoggerInterface;
use Spartrak\B2b\Model\Document\Storage;

/**
 * GET /business/document/view/id/<n> — the chip's "معاينة" (preview) link.
 *
 * Serves the file only to the customer who uploaded it; anyone else gets the
 * same 404 as a missing id, so ids cannot be probed. The files are outside
 * the web root (Spartrak_B2b Storage), so this is the only way to them.
 *
 * Headers: the content type sniffed at upload (never one derived from the
 * name), `nosniff` so a browser cannot reinterpret it, and `no-store` because
 * a business's tax card has no place in a shared or disk cache.
 */
class View extends Action implements HttpGetActionInterface
{
    public function __construct(
        Context $context,
        private readonly CustomerSession $customerSession,
        private readonly Storage $storage,
        private readonly RawFactory $rawFactory,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Raw
    {
        $result = $this->rawFactory->create();
        $document = $this->storage->getById((int) $this->getRequest()->getParam('id'));

        if (!$this->customerSession->isLoggedIn()
            || $document === null
            || $document->getCustomerId() !== (int) $this->customerSession->getCustomerId()
            || !$this->storage->fileExists($document)
        ) {
            return $result->setHttpResponseCode(404)->setContents('');
        }

        try {
            $contents = $this->storage->read($document);
        } catch (\Exception $e) {
            $this->logger->error('Spartrak_B2bStorefront: document could not be read', ['exception' => $e]);

            return $result->setHttpResponseCode(404)->setContents('');
        }

        // RFC 6266 / 5987: an ASCII fallback plus the UTF-8 name, so an
        // Arabic file name survives without breaking the header.
        $name = $document->getOriginalName();
        $ascii = (string) preg_replace('/[^A-Za-z0-9._-]+/', '_', $name);

        return $result
            ->setHeader('Content-Type', $document->getMimeType(), true)
            ->setHeader(
                'Content-Disposition',
                sprintf('inline; filename="%s"; filename*=UTF-8\'\'%s', $ascii, rawurlencode($name)),
                true
            )
            ->setHeader('X-Content-Type-Options', 'nosniff', true)
            ->setHeader('Cache-Control', 'private, no-store, max-age=0', true)
            ->setContents($contents);
    }
}
