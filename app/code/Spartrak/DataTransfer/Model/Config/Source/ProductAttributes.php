<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Config\Source;

use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * The product attributes that can round-trip through the Excel sheet.
 *
 * Only inputs whose value Magento's import accepts as a plain cell: text,
 * textarea, price, weight, select, multiselect, date. Excluded on purpose:
 *   - media and gallery attributes (files, not cells);
 *   - `sku` (always the first column — it is the key);
 *   - category, URL and tier-price data (structures the import treats
 *     specially, and a round-trip through a flat sheet can damage);
 *   - Yes/No attributes, whose import value is a TRANSLATED "Yes"/"No" — in an
 *     Arabic admin that is "نعم", which the import does not accept.
 */
class ProductAttributes implements OptionSourceInterface
{
    private const INPUTS = ['text', 'textarea', 'price', 'weight', 'select', 'multiselect', 'date'];

    private const EXCLUDED = [
        'sku', 'category_ids', 'url_key', 'url_path', 'tier_price', 'media_gallery', 'gallery',
        'image', 'small_image', 'thumbnail', 'swatch_image', 'quantity_and_stock_status',
        'options_container', 'custom_layout_update', 'custom_layout_update_file', 'page_layout',
        'custom_design', 'msrp_display_actual_price_type', 'price_view', 'shipment_type',
    ];

    public function __construct(
        private readonly CollectionFactory $collectionFactory
    ) {
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function toOptionArray(): array
    {
        $collection = $this->collectionFactory->create()
            ->addFieldToFilter('frontend_input', ['in' => self::INPUTS])
            ->addFieldToFilter('attribute_code', ['nin' => self::EXCLUDED])
            ->setOrder('frontend_label', 'ASC');

        $options = [];

        foreach ($collection as $attribute) {
            $label = trim((string) $attribute->getFrontendLabel());
            $code = (string) $attribute->getAttributeCode();
            $options[] = ['value' => $code, 'label' => ($label !== '' ? $label : $code) . ' [' . $code . ']'];
        }

        return $options;
    }
}
