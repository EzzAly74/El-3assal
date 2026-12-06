<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model\ResourceModel\Request\Grid;

use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;

/**
 * B2B › Quotations: the request table with the customer's name and company
 * from customer_grid_flat (the indexed table the customer grid reads), so
 * the sales team can find a request by who sent it.
 *
 * The company column exists only after the customer_grid indexer has run
 * with Spartrak_B2b installed; it is joined only when it is there (the same
 * guard as Spartrak_B2b's application queue).
 */
class Collection extends SearchResult
{
    /**
     * @inheritDoc
     */
    protected function _initSelect()
    {
        parent::_initSelect();

        $gridTable = $this->getTable('customer_grid_flat');
        $columns = ['customer_name' => 'customer.name', 'customer_email' => 'customer.email'];

        if ($this->getConnection()->tableColumnExists($gridTable, 'b2b_company_name')) {
            $columns['company_name'] = 'customer.b2b_company_name';
            $this->addFilterToMap('company_name', 'customer.b2b_company_name');
        }

        $this->getSelect()->joinLeft(
            ['customer' => $gridTable],
            'customer.entity_id = main_table.customer_id',
            $columns
        );

        $this->addFilterToMap('customer_name', 'customer.name');
        $this->addFilterToMap('customer_email', 'customer.email');
        $this->addFilterToMap('entity_id', 'main_table.entity_id');
        $this->addFilterToMap('created_at', 'main_table.created_at');

        return $this;
    }
}
