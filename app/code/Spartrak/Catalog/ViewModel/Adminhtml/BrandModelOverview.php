<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\ViewModel\Adminhtml;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Spartrak\Catalog\Api\BrandModelLinksInterface;
use Spartrak\Catalog\Model\BrandModel\OptionLabels;
use Spartrak\Catalog\Model\BrandModel\SheetImporter;

/**
 * Rows for Catalog > Inventory > Brands & Models: each brand (in the admin's
 * option order) with its linked models. Two label queries and one link query
 * for the whole page, whatever the number of brands.
 */
class BrandModelOverview implements ArgumentInterface
{
    public function __construct(
        private readonly BrandModelLinksInterface $links,
        private readonly OptionLabels $optionLabels,
        private readonly UrlInterface $urlBuilder
    ) {
    }

    /**
     * @return array<int, array{id: int, label: string, models: string[], editUrl: string}>
     */
    public function getBrands(): array
    {
        try {
            $brands = $this->optionLabels->adminLabels(OptionLabels::BRAND);
            $models = $this->optionLabels->adminLabels(OptionLabels::MODEL);
        } catch (LocalizedException $exception) {
            return [];
        }

        $order = array_flip(array_keys($models));
        $all = $this->links->getAll();
        $rows = [];

        foreach ($brands as $id => $label) {
            $modelIds = $all[$id] ?? [];
            usort($modelIds, static fn (int $a, int $b): int => ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX));
            $names = [];

            foreach ($modelIds as $modelId) {
                if (isset($models[$modelId])) {
                    $names[] = $models[$modelId];
                }
            }

            $rows[] = [
                'id' => $id,
                'label' => $label,
                'models' => $names,
                'editUrl' => $this->urlBuilder->getUrl('spartrak_catalog/brandmodel/edit', ['brand' => $id]),
            ];
        }

        return $rows;
    }

    public function getExportUrl(): string
    {
        return $this->urlBuilder->getUrl('spartrak_catalog/brandmodel/export');
    }

    public function getImportUrl(): string
    {
        return $this->urlBuilder->getUrl('spartrak_catalog/brandmodel/import');
    }

    public function getBrandHeader(): string
    {
        return SheetImporter::header(OptionLabels::BRAND);
    }

    public function getModelHeader(): string
    {
        return SheetImporter::header(OptionLabels::MODEL);
    }
}
