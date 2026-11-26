<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Stores > Configuration > Catalog > Catalog > Excel product sheet.
 *
 * Which product attributes the sheet carries is the merchant's decision, not
 * a list frozen in code: a new spec attribute becomes editable in Excel by
 * ticking it, with no deploy.
 */
class Config
{
    public const XML_PATH_PRODUCT_ATTRIBUTES = 'catalog/spartrak_excel/product_attributes';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * @return string[] attribute codes, in the configured order
     */
    public function getProductAttributes(): array
    {
        $value = (string) $this->scopeConfig->getValue(self::XML_PATH_PRODUCT_ATTRIBUTES);

        return array_values(array_unique(array_filter(array_map('trim', explode(',', $value)))));
    }
}
