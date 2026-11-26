<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Product;

use Magento\Catalog\Model\Product\Url as ProductUrl;

/**
 * The URL key a product CREATED by the sheet gets: its name AND its SKU.
 *
 * Magento's import builds a new product's URL key from the name alone and
 * refuses the whole sheet when two rows build the same key. A catalogue named
 * in Arabic cannot pass that: transliteration drops the Arabic, so
 * "طلمبة مياة 352 AUTOPUMP" and every other AUTOPUMP pump collapse to the same
 * Latin fragment, and a name with no Latin in it to an empty key — thousands
 * of "already generated for an item with the SKU" errors on one upload.
 *
 * The SKU is unique, so name + SKU is unique; the Latin part of the name (brand,
 * engine model) is kept for search engines. It is formatted by the same
 * Product\Url::formatUrlKey() the import uses, so the store's transliteration
 * setting applies exactly as it would to a name. Only new products get one:
 * an existing product's URL key, and the redirects built on it, are never
 * touched by a sheet (see Importer::parts()).
 */
class NewProductUrlKey
{
    public function __construct(
        private readonly ProductUrl $productUrl
    ) {
    }

    /**
     * @param array<string, string> $values one sheet row, import code => value
     */
    public function forRow(array $values): string
    {
        $name = $values['name'] ?? '';

        if ($name === Importer::EMPTY_VALUE) {
            $name = '';
        }

        return (string) $this->productUrl->formatUrlKey(trim($name . ' ' . $values['sku']));
    }
}
