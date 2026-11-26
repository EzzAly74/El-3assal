<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Model;

use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Sales\Api\Data\OrderInterface;

/**
 * Streams an order's method document — the one response both the admin and
 * the customer controller send, so the two cannot drift on headers.
 *
 * Access is the CALLER's decision (ACL on one side, order ownership on the
 * other). This class only answers "send the file of this order, or 404".
 */
class MethodDocumentResponse
{
    public function __construct(
        private readonly RawFactory $rawFactory,
        private readonly MethodDocument $methodDocument,
        private readonly MethodDocumentStorage $storage
    ) {
    }

    public function create(OrderInterface $order): Raw
    {
        $result = $this->rawFactory->create();
        $path = $this->methodDocument->getPath($order);

        // has(), not just a path: a document on an order whose method no
        // longer takes one is not served either.
        if ($path === null || !$this->methodDocument->has($order)) {
            return $this->notFound();
        }

        $file = $this->storage->read($path);

        $result->setHeader('Content-Type', $file['type'], true);
        $result->setHeader('X-Content-Type-Options', 'nosniff', true);
        $result->setHeader('Content-Security-Policy', "default-src 'none'; sandbox", true);
        $result->setHeader(
            'Content-Disposition',
            sprintf('inline; filename="%s"', $this->methodDocument->getFileName($order)),
            true
        );
        // Per-order personal data: never in a shared cache. `private` still
        // lets the customer's own browser reuse it while they stay on the page.
        $result->setHeader('Cache-Control', 'private, max-age=600', true);

        return $result->setContents($file['contents']);
    }

    public function notFound(): Raw
    {
        return $this->rawFactory->create()->setHttpResponseCode(404)->setContents('');
    }
}
