<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model;

use Magento\Framework\Model\AbstractModel;
use Spartrak\Rfq\Model\ResourceModel\Item as ItemResource;

/**
 * One priced line of a quotation (spartrak_rfq_item). Three shapes in Figma
 * B3: priced with a discount (struck original, net), priced without one, and
 * «مش متوفرة» (not available: no price, never added to the cart).
 */
class Item extends AbstractModel
{
    protected function _construct(): void
    {
        $this->_init(ItemResource::class);
    }

    public function isAvailable(): bool
    {
        return (bool) $this->getData('is_available');
    }

    public function getQty(): float
    {
        return (float) $this->getData('qty');
    }

    public function getOriginalPrice(): float
    {
        return (float) $this->getData('original_price');
    }

    public function getDiscountPercent(): float
    {
        return (float) $this->getData('discount_percent');
    }

    public function getUnitPrice(): float
    {
        return (float) $this->getData('unit_price');
    }

    public function getRowTotal(): float
    {
        return (float) $this->getData('row_total');
    }

    public function getProductId(): ?int
    {
        $id = (int) $this->getData('product_id');

        return $id > 0 ? $id : null;
    }
}
