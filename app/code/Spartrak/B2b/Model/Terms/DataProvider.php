<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Terms;

use Magento\Framework\Api\Filter;
use Magento\Ui\DataProvider\AbstractDataProvider;
use Spartrak\B2b\Model\AccountType;

/**
 * Feeds the B2B › Terms and Conditions form: both account types' texts at
 * once, as `<type>_content_en` / `<type>_content_ar`.
 *
 * The form edits a fixed pair of rows, not one record picked by id, so there
 * is no request id. Magento\Ui\Component\Form::getDataSourceData() then looks
 * up `$data[null]`, i.e. the '' key — which is why getData() returns its
 * payload under ''. It also calls addFilter() unconditionally; with no
 * collection behind this provider that is a no-op.
 */
class DataProvider extends AbstractDataProvider
{
    /** @var array<string, array<string, string>>|null */
    private ?array $loadedData = null;

    /**
     * @param string $name
     * @param string $primaryFieldName
     * @param string $requestFieldName
     * @param TermsRepository $termsRepository
     * @param array<string, mixed> $meta
     * @param array<string, mixed> $data
     */
    public function __construct(
        $name,
        $primaryFieldName,
        $requestFieldName,
        private readonly TermsRepository $termsRepository,
        array $meta = [],
        array $data = []
    ) {
        parent::__construct($name, $primaryFieldName, $requestFieldName, $meta, $data);
    }

    /**
     * @inheritDoc
     *
     * @return array<string, array<string, string>>
     */
    public function getData(): array
    {
        if ($this->loadedData !== null) {
            return $this->loadedData;
        }

        $values = [];

        foreach (AccountType::all() as $accountType) {
            $row = $this->termsRepository->get($accountType);
            $values[$accountType . '_content_en'] = $row['content_en'] ?? '';
            $values[$accountType . '_content_ar'] = $row['content_ar'] ?? '';
        }

        return $this->loadedData = ['' => $values];
    }

    /**
     * @inheritDoc
     */
    public function addFilter(Filter $filter): void
    {
    }
}
