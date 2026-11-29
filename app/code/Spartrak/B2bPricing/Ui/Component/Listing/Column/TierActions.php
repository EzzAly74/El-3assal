<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Ui\Component\Listing\Column;

use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;

/**
 * Edit and Delete for each tier row.
 *
 * The delete confirmation says what deleting actually costs, because the
 * consequence is not obvious from the word "delete": the tier's two customer
 * groups go with it and every member drops back to the standard business
 * price. An admin who thinks they are tidying up an unused row should be able
 * to tell from the dialog that they are not.
 */
class TierActions extends Column
{
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly UrlInterface $urlBuilder,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    /**
     * @inheritDoc
     */
    public function prepareDataSource(array $dataSource): array
    {
        if (!isset($dataSource['data']['items'])) {
            return $dataSource;
        }

        $fieldName = $this->getData('name');

        foreach ($dataSource['data']['items'] as &$item) {
            if (!isset($item['tier_id'])) {
                continue;
            }

            $tierId = (int) $item['tier_id'];
            $code = (string) ($item['code'] ?? $tierId);

            $item[$fieldName]['edit'] = [
                'href' => $this->urlBuilder->getUrl('spartrak_b2bpricing/tier/edit', ['tier_id' => $tierId]),
                'label' => __('Edit'),
            ];

            $item[$fieldName]['delete'] = [
                'href' => $this->urlBuilder->getUrl('spartrak_b2bpricing/tier/delete', ['tier_id' => $tierId]),
                'label' => __('Delete'),
                'post' => true,
                'confirm' => [
                    'title' => __('Delete the "%1" tier?', $code),
                    'message' => __(
                        'Its two customer groups are deleted with it, and everybody in them goes back to '
                        . 'the standard business price for their account type. This cannot be undone.'
                    ),
                ],
            ];
        }

        return $dataSource;
    }
}
