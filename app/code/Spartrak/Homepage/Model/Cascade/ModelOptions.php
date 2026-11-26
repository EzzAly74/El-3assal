<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Homepage\Model\Cascade;

use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Eav\Model\Entity\Attribute;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Config;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Spartrak\Catalog\Api\BrandModelLinksInterface;
use Spartrak\Catalog\Model\AttributeFilterUrl;
use Spartrak\Homepage\Model\ResourceModel\CascadeModelIndex;

/**
 * Options for the finder's Model (الموديل) field — the `model` attribute, the
 * same one the PLP's layered navigation offers as its الموديل filter.
 *
 * ===========================================================================
 * SCOPED TO THE CHOSEN BRAND, AND FETCHED, NEVER INLINED
 * ===========================================================================
 * `model` carries thousands of options. Rendering them into the homepage
 * would put tens of kilobytes of <option> markup in front of every visitor on
 * the page whose LCP matters most, for a control most of them never open. So
 * the list is served by Controller\Ajax\ModelOptions, on demand — the finder
 * asks for it once Brand, the field before Model, is chosen.
 *
 * Since 2026-11-24 Brand and Model are the finder's FIRST two fields, so the
 * list depends on the brand alone, and it is the intersection of two facts:
 *
 *   LINKED     the brand's models in Spartrak_Catalog's brand -> model links
 *              (Catalog > Inventory > Brands & Models);
 *   IN STOCK   models that have at least one enabled, visible product of that
 *              brand (catalog_product_index_eav, ResourceModel\CascadeModelIndex).
 *
 * So a shopper is only offered a model that both belongs to the brand and
 * leads to a non-empty page. A brand with NO links at all falls back to the
 * second fact alone (the models its products carry) — the relation applies to
 * the brands it names and nothing breaks for the rest while it is filled in.
 *
 * Two halves, cached differently because they change differently:
 *
 *   LABELS + ORDER  the attribute's own option table, store-labelled, in the
 *                   admin's sort order (Stores > Attributes > Product > model
 *                   > Manage Options). Cached per store and cleaned by
 *                   EAV_ATTRIBUTE, which every attribute save cleans — so an
 *                   edited option label shows up on the next request.
 *   WHICH ONES      one primary-key read of the brand's links plus one
 *                   DISTINCT query on Magento's EAV filter index, per brand.
 *                   Not cached here: it follows the catalog, and the
 *                   endpoint's own Cache-Control already lets the browser
 *                   reuse it.
 */
class ModelOptions
{
    private const MODEL_ATTRIBUTE = 'model';

    private const BRAND_ATTRIBUTE = 'brand';

    private const CACHE_KEY_PREFIX = 'spartrak_cascade_model_options_';

    /** @var array<int, array<int, array{value: string, label: string, url: string}>> */
    private array $catalog = [];

    /** @var array<string, int> */
    private array $attributeIds = [];

    public function __construct(
        private readonly ProductAttributeRepositoryInterface $attributeRepository,
        private readonly CascadeModelIndex $index,
        private readonly AttributeFilterUrl $filterUrl,
        private readonly StoreManagerInterface $storeManager,
        private readonly CacheInterface $cache,
        private readonly SerializerInterface $serializer,
        private readonly LoggerInterface $logger,
        private readonly BrandModelLinksInterface $links
    ) {
    }

    /**
     * Whether the finder should render a Model field at all.
     *
     * False only when the attribute genuinely does not exist on this install,
     * in which case a field that can never fill would be a dead control.
     */
    public function isAvailable(): bool
    {
        return $this->attributeId(self::MODEL_ATTRIBUTE) > 0;
    }

    /**
     * The `brand` and `model` attribute ids — what the category levels filter
     * the EAV index on once Brand and Model are chosen. 0 for one that does
     * not exist on this install.
     *
     * @return array{brand: int, model: int}
     */
    public function getFilterAttributeIds(): array
    {
        return [
            'brand' => $this->attributeId(self::BRAND_ATTRIBUTE),
            'model' => $this->attributeId(self::MODEL_ATTRIBUTE),
        ];
    }

    /**
     * The brand's models that have products, in admin option order.
     *
     * @param int $brandOptionId 0 = no brand chosen (every model with products)
     * @return array<int, array{value: string, label: string, url: string}>
     */
    public function getOptions(int $brandOptionId): array
    {
        $modelAttributeId = $this->attributeId(self::MODEL_ATTRIBUTE);

        if ($modelAttributeId <= 0) {
            return [];
        }

        try {
            $storeId = (int) $this->storeManager->getStore()->getId();
        } catch (NoSuchEntityException $exception) {
            return [];
        }

        $all = $this->allOptions($storeId);

        if ($all === []) {
            return [];
        }

        $brandOptionId = max(0, $brandOptionId);

        try {
            $linked = $brandOptionId > 0 ? $this->links->getModelIds($brandOptionId) : [];
            $present = array_flip($this->index->getOptionIds(
                $storeId,
                $modelAttributeId,
                $brandOptionId > 0 ? $this->attributeId(self::BRAND_ATTRIBUTE) : 0,
                $brandOptionId,
                $linked
            ));
        } catch (\Exception $exception) {
            $this->logger->error(
                'Spartrak_Homepage: cascade finder could not read model options: ' . $exception->getMessage(),
                ['exception' => $exception]
            );

            return [];
        }

        $options = [];

        foreach ($all as $option) {
            if (isset($present[(int) $option['value']])) {
                $options[] = $option;
            }
        }

        return $options;
    }

    /**
     * Every `model` option for the store, labelled and in admin order.
     *
     * @return array<int, array{value: string, label: string, url: string}>
     */
    private function allOptions(int $storeId): array
    {
        if (isset($this->catalog[$storeId])) {
            return $this->catalog[$storeId];
        }

        $cacheKey = self::CACHE_KEY_PREFIX . $storeId;
        $cached = $this->cache->load($cacheKey);

        if (is_string($cached) && $cached !== '') {
            try {
                $decoded = $this->serializer->unserialize($cached);

                if (is_array($decoded)) {
                    return $this->catalog[$storeId] = $decoded;
                }
            } catch (\InvalidArgumentException $exception) {
                // Corrupt entry: rebuilt and overwritten below rather than
                // failing the lookup, but recorded so it is not invisible.
                $this->logger->warning(
                    'Spartrak_Homepage: discarded an unreadable model option cache entry: '
                    . $exception->getMessage()
                );
            }
        }

        $options = $this->buildOptions();

        // Config as well as EAV_ATTRIBUTE: each option carries an absolute
        // URL, so a base-URL change has to drop the entry too.
        $this->cache->save(
            $this->serializer->serialize($options),
            $cacheKey,
            [Attribute::CACHE_TAG, Config::CACHE_TAG]
        );

        return $this->catalog[$storeId] = $options;
    }

    /**
     * @return array<int, array{value: string, label: string, url: string}>
     */
    private function buildOptions(): array
    {
        try {
            $attribute = $this->attributeRepository->get(self::MODEL_ATTRIBUTE);
        } catch (NoSuchEntityException $exception) {
            return [];
        }

        // The repository's interface does not declare getSource(); the EAV
        // attribute it returns does.
        if (!$attribute instanceof AbstractAttribute) {
            return [];
        }

        $source = $attribute->getSource();
        $options = [];

        // A LIST of rows, not a map keyed by option id: PHP re-types numeric
        // string keys to int, which is the TypeError BrandNavigation records.
        // Called with SourceInterface's own signature; the empty placeholder
        // row that adds has no value and is skipped below.
        foreach ($source->getAllOptions() as $option) {
            $label = isset($option['label']) ? trim((string) $option['label']) : '';
            $value = isset($option['value']) ? trim((string) $option['value']) : '';

            if ($label === '' || $value === '') {
                continue;
            }

            $options[] = [
                'value' => $value,
                'label' => $label,
                'url' => $this->filterUrl->build(self::MODEL_ATTRIBUTE, $label, $value),
            ];
        }

        return $options;
    }

    private function attributeId(string $code): int
    {
        if (isset($this->attributeIds[$code])) {
            return $this->attributeIds[$code];
        }

        try {
            $id = (int) $this->attributeRepository->get($code)->getAttributeId();
        } catch (NoSuchEntityException $exception) {
            $id = 0;
        }

        return $this->attributeIds[$code] = $id;
    }
}
