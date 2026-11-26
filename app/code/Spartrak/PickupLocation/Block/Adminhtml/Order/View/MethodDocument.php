<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Block\Adminhtml\Order\View;

use Magento\Backend\Block\Template\Context;
use Magento\Framework\Phrase;
use Magento\Framework\Registry;
use Magento\Sales\Block\Adminhtml\Order\AbstractOrder;
use Magento\Sales\Helper\Admin;
use Spartrak\PickupLocation\Controller\Adminhtml\MethodDocument\Save;
use Spartrak\PickupLocation\Model\FulfilmentChannel;
use Spartrak\PickupLocation\Model\MethodDocument as MethodDocumentModel;
use Spartrak\PickupLocation\Model\MethodDocumentStorage;

/**
 * The "Delivery document" panel on the admin order view.
 *
 * Shown only where Model\MethodDocument::isApplicable() says a document
 * belongs (شحن, and station collections without a driver). Always optional.
 * An admin without the attach resource still sees the current document,
 * read-only.
 */
class MethodDocument extends AbstractOrder
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        Registry $registry,
        Admin $adminHelper,
        private readonly MethodDocumentModel $methodDocument,
        private readonly MethodDocumentStorage $storage,
        private readonly FulfilmentChannel $channel,
        array $data = []
    ) {
        parent::__construct($context, $registry, $adminHelper, $data);
    }

    public function isApplicable(): bool
    {
        return $this->methodDocument->isApplicable($this->getOrder());
    }

    public function hasDocument(): bool
    {
        return $this->methodDocument->has($this->getOrder());
    }

    /**
     * The method the document belongs to — "Collect from depot", etc.
     */
    public function getMethodLabel(): Phrase
    {
        return $this->channel->getLabel($this->getOrder());
    }

    public function canEdit(): bool
    {
        return $this->_authorization->isAllowed(Save::ADMIN_RESOURCE);
    }

    public function getViewUrl(): string
    {
        return $this->getUrl('spartrak_pickup/methodDocument/view', [
            'order_id' => $this->getOrder()->getEntityId(),
            // Busts the browser cache when the document is replaced; the
            // response itself is `private` so it is never shared.
            'v' => $this->methodDocument->getVersion($this->getOrder()),
        ]);
    }

    public function getSaveUrl(): string
    {
        return $this->getUrl('spartrak_pickup/methodDocument/save', [
            'order_id' => $this->getOrder()->getEntityId(),
        ]);
    }

    public function getAcceptAttribute(): string
    {
        return implode(',', array_map(
            static fn (string $extension): string => '.' . $extension,
            $this->storage->getAllowedExtensions()
        ));
    }
}
