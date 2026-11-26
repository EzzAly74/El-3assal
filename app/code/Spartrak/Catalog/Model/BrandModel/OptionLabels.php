<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Model\BrandModel;

use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\Exception\LocalizedException;
use Spartrak\Catalog\Model\ResourceModel\AttributeOptionLabels;

/**
 * Label <-> option id for the `brand` and `model` attributes, as the Excel
 * sheets and the admin page need them.
 *
 * MATCHING. A cell is matched against the option's ADMIN label first (what the
 * product sheet writes, per Spartrak_DataTransfer's README), then against its
 * store-view labels, so a sheet typed with the Arabic or the English store
 * label still resolves. Case, surrounding spaces, repeated spaces and
 * Arabic-Indic digits are ignored.
 *
 * AMBIGUITY IS AN ANSWER, NOT A GUESS. When one label belongs to two options,
 * find() returns null and isAmbiguous() says why, so the caller can name the
 * problem instead of silently linking the wrong one.
 */
class OptionLabels
{
    public const BRAND = 'brand';

    public const MODEL = 'model';

    private const DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.',
    ];

    /** @var array<string, array{options: array<int, array{id: int, admin: string, labels: string[]}>, admin: array<string, int[]>, store: array<string, int[]>}> */
    private array $loaded = [];

    public function __construct(
        private readonly EavConfig $eavConfig,
        private readonly AttributeOptionLabels $labels
    ) {
    }

    /**
     * @throws LocalizedException when the attribute does not exist on this install
     */
    public function attributeId(string $attributeCode): int
    {
        $attribute = $this->eavConfig->getAttribute(Product::ENTITY, $attributeCode);
        $id = (int) $attribute->getId();

        if ($id <= 0) {
            throw new LocalizedException(__('The product attribute "%1" does not exist.', $attributeCode));
        }

        return $id;
    }

    /**
     * Options in the admin's order, with their admin label.
     *
     * @return array<int, array{id: int, admin: string, labels: string[]}>
     * @throws LocalizedException
     */
    public function options(string $attributeCode): array
    {
        return $this->index($attributeCode)['options'];
    }

    /**
     * @return array<int, string> option id => admin label
     * @throws LocalizedException
     */
    public function adminLabels(string $attributeCode): array
    {
        $labels = [];

        foreach ($this->options($attributeCode) as $option) {
            $labels[$option['id']] = $option['admin'];
        }

        return $labels;
    }

    /**
     * The option id a cell names, or null when none (or more than one) does.
     *
     * @throws LocalizedException
     */
    public function find(string $attributeCode, string $label): ?int
    {
        $ids = $this->candidates($attributeCode, $label);

        return count($ids) === 1 ? $ids[0] : null;
    }

    /**
     * @throws LocalizedException
     */
    public function isAmbiguous(string $attributeCode, string $label): bool
    {
        return count($this->candidates($attributeCode, $label)) > 1;
    }

    /**
     * Drops what was read, so the next lookup sees options created since.
     */
    public function reset(?string $attributeCode = null): void
    {
        if ($attributeCode === null) {
            $this->loaded = [];

            return;
        }

        unset($this->loaded[$attributeCode]);
    }

    public static function normalise(string $label): string
    {
        $label = strtr($label, self::DIGITS);

        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $label)));
    }

    /**
     * @return int[]
     * @throws LocalizedException
     */
    private function candidates(string $attributeCode, string $label): array
    {
        $key = self::normalise($label);

        if ($key === '') {
            return [];
        }

        $index = $this->index($attributeCode);

        return $index['admin'][$key] ?? $index['store'][$key] ?? [];
    }

    /**
     * @return array{options: array<int, array{id: int, admin: string, labels: string[]}>, admin: array<string, int[]>, store: array<string, int[]>}
     * @throws LocalizedException
     */
    private function index(string $attributeCode): array
    {
        if (isset($this->loaded[$attributeCode])) {
            return $this->loaded[$attributeCode];
        }

        $options = $this->labels->load($this->attributeId($attributeCode));
        $admin = [];
        $store = [];

        foreach ($options as $option) {
            $adminKey = self::normalise($option['admin']);

            if ($adminKey !== '') {
                $admin[$adminKey][] = $option['id'];
            }

            foreach ($option['labels'] as $label) {
                $storeKey = self::normalise($label);

                if ($storeKey !== '' && !in_array($option['id'], $store[$storeKey] ?? [], true)) {
                    $store[$storeKey][] = $option['id'];
                }
            }
        }

        return $this->loaded[$attributeCode] = ['options' => $options, 'admin' => $admin, 'store' => $store];
    }
}
