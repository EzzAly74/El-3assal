<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Ui\Component\Listing\Column;

use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;

/**
 * One action per row: Review, which opens the customer.
 *
 * NOT an inline Approve link. Approving is the decision this whole screen
 * exists to support, and it should be made while looking at the tax number,
 * the commercial register and the order history — all of which are on the
 * customer page, where the Approve and Reject buttons live. A one-click
 * Approve in a grid row is a click somebody makes by accident on the wrong
 * line. The mass action is there for the case where the admin has already
 * reviewed a batch and genuinely means all of them.
 */
class ApplicationActions extends Column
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
            if (!isset($item['entity_id'])) {
                continue;
            }

            $item[$fieldName]['review'] = [
                'href' => $this->urlBuilder->getUrl('spartrak_b2b/application/review', ['id' => $item['entity_id']]),
                'label' => __('Review'),
                'hidden' => false,
            ];
        }

        return $dataSource;
    }
}
