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
 * Edit / Delete links on the application-documents grid.
 */
class DocumentTypeActions extends Column
{
    /**
     * @param ContextInterface $context
     * @param UiComponentFactory $uiComponentFactory
     * @param UrlInterface $urlBuilder
     * @param array<string, mixed> $components
     * @param array<string, mixed> $data
     */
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
     *
     * @param array<string, mixed> $dataSource
     *
     * @return array<string, mixed>
     */
    public function prepareDataSource(array $dataSource): array
    {
        if (!isset($dataSource['data']['items'])) {
            return $dataSource;
        }

        $fieldName = $this->getData('name');

        foreach ($dataSource['data']['items'] as &$item) {
            if (!isset($item['type_id'])) {
                continue;
            }

            $typeId = (int) $item['type_id'];

            $item[$fieldName]['edit'] = [
                'href' => $this->urlBuilder->getUrl('spartrak_b2b/documenttype/edit', ['type_id' => $typeId]),
                'label' => __('Edit'),
            ];

            $item[$fieldName]['delete'] = [
                'href' => $this->urlBuilder->getUrl('spartrak_b2b/documenttype/delete', ['type_id' => $typeId]),
                'label' => __('Delete'),
                'post' => true,
                'confirm' => [
                    'title' => __('Delete the "%1" document?', (string) ($item['code'] ?? $typeId)),
                    'message' => __(
                        'Applicants will no longer be asked for it. Files customers already uploaded '
                        . 'are kept. To pause it instead, disable it.'
                    ),
                ],
            ];
        }

        return $dataSource;
    }
}
