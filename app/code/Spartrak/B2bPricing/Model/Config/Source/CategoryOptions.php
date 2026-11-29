<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Config\Source;

use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * The category picker on the tier form's exclusions.
 *
 * Rendered as an INDENTED FLAT LIST rather than a bare alphabetical one: on
 * this catalogue "بستم" is meaningless without the branch it hangs from, and
 * two branches can legitimately hold a category of the same name.
 *
 * ONE QUERY, ONE PASS
 * ===================
 * The collection is walked once to index children by parent, then walked
 * depth-first in PHP. The naive version — load children per node — is a
 * hundred-query admin page on a tree of 7 → 53 → 360.
 *
 * WHY THIS IS NOT Spartrak_Homepage's CategoryOptions
 * ===================================================
 * That class exists and does the same job. Reusing it would make B2B pricing
 * depend on the homepage-content module — a dependency with no meaning,
 * which would make this module impossible to install without one it has
 * nothing to do with. If a third module ever needs the same list, the right
 * move is to lift it into Spartrak_Catalog, which both already depend on in
 * spirit, rather than to pick one of them to depend on the other.
 */
class CategoryOptions implements OptionSourceInterface
{
    /** @var array<int, array{value: int, label: string}>|null */
    private ?array $options = null;

    public function __construct(
        private readonly CollectionFactory $collectionFactory
    ) {
    }

    /**
     * @return array<int, array{value: int, label: string}>
     */
    public function toOptionArray(): array
    {
        if ($this->options === null) {
            $this->options = $this->build();
        }

        return $this->options;
    }

    /**
     * @return array<int, array{value: int, label: string}>
     */
    private function build(): array
    {
        $collection = $this->collectionFactory->create();
        $collection->addAttributeToSelect('name');
        $collection->addAttributeToSort('path', 'ASC');
        $collection->addAttributeToSort('position', 'ASC');

        $childrenByParent = [];
        $names = [];

        foreach ($collection as $category) {
            // Level 0 is the invisible tree root and level 1 is a store's
            // root category — excluding either would mean excluding
            // everything, which is not a thing an admin means to click.
            if ((int) $category->getLevel() < 2) {
                continue;
            }

            $childrenByParent[(int) $category->getParentId()][] = (int) $category->getId();
            $names[(int) $category->getId()] = (string) $category->getName();
        }

        $options = [];

        foreach (array_keys($childrenByParent) as $parentId) {
            // Start from every parent whose own id is not itself a child —
            // the top of each visible branch.
            if (isset($names[$parentId])) {
                continue;
            }

            $this->appendBranch($parentId, 0, $childrenByParent, $names, $options);
        }

        return $options;
    }

    /**
     * @param array<int, int[]> $childrenByParent
     * @param array<int, string> $names
     * @param array<int, array{value: int, label: string}> $options
     */
    private function appendBranch(
        int $parentId,
        int $depth,
        array $childrenByParent,
        array $names,
        array &$options
    ): void {
        foreach ($childrenByParent[$parentId] ?? [] as $categoryId) {
            $options[] = [
                'value' => $categoryId,
                'label' => str_repeat('— ', $depth) . ($names[$categoryId] ?? (string) $categoryId),
            ];

            $this->appendBranch($categoryId, $depth + 1, $childrenByParent, $names, $options);
        }
    }
}
