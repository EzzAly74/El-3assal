<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Model\Operator;

use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Ui\DataProvider\AbstractDataProvider;
use Spartrak\PickupLocation\Model\ResourceModel\Operator\CollectionFactory;

/**
 * Feeds the operator edit form.
 *
 * The DataPersistor branch is what makes a failed save survivable: the Save
 * controller stashes the rejected input under the same key, and this reads it
 * back so the admin returns to a filled form with an error message rather than
 * an empty one. Cleared immediately after, so it cannot leak into the NEXT
 * form the admin opens.
 */
class DataProvider extends AbstractDataProvider
{
    /** @var array<int, array<string, mixed>>|null */
    private ?array $loadedData = null;

    public function __construct(
        $name,
        $primaryFieldName,
        $requestFieldName,
        CollectionFactory $collectionFactory,
        private readonly DataPersistorInterface $dataPersistor,
        private readonly RequestInterface $request,
        array $meta = [],
        array $data = []
    ) {
        $this->collection = $collectionFactory->create();

        parent::__construct($name, $primaryFieldName, $requestFieldName, $meta, $data);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getData(): array
    {
        if ($this->loadedData !== null) {
            return $this->loadedData;
        }

        $this->loadedData = [];

        foreach ($this->collection->getItems() as $entity) {
            $this->loadedData[$entity->getId()] = $entity->getData();
        }

        $stashed = $this->dataPersistor->get('spartrak_pickup_operator');

        if (!empty($stashed)) {
            $entityId = (int) ($stashed['operator_id'] ?? 0);
            $this->loadedData[$entityId] = $stashed;
            $this->dataPersistor->clear('spartrak_pickup_operator');
        }

        return $this->loadedData;
    }

    /**
     * Locks `code` once the operator exists.
     *
     * ===========================================================================
     * WHY THE CODE IS FIXED AFTER THE FIRST SAVE
     * ===========================================================================
     * It is this entity's stable identifier, not a label. The storefront's depot
     * filter round-trips it, and it is the value a merchant uses to talk about
     * one network rather than another. Nothing in the codebase names a
     * particular code — the behaviour that depends on an operator is the
     * `requires_consignment` flag beside it, which is a fact about the network
     * and moves with the row — but an identifier that changes underneath the
     * things holding it is a class of bug with no error message: a saved filter
     * link stops matching, and nothing on screen says why.
     *
     * The two NAME fields are the editable labels. Renaming the operator is
     * what an admin actually wants when they reach for this field.
     *
     * ===========================================================================
     * DISABLED IS A COURTESY; THE CONTROLLER IS THE RULE
     * ===========================================================================
     * A disabled input is not posted and anyone can post the form without it, so
     * Controller\Adminhtml\Operator\Save refuses a changed code independently.
     * This is what stops an admin typing into a field whose value will be
     * rejected — the same split this module already uses for the consignment
     * form's payment gate.
     *
     * ON `getMeta()`, NOT ON THE FORM XML: the field is editable on a NEW
     * operator and fixed on an existing one, which is a per-record answer and
     * therefore not something the XML can state.
     *
     * @return array<string, mixed>
     */
    public function getMeta(): array
    {
        $meta = parent::getMeta();

        if ($this->isExistingRecord()) {
            $meta['general']['children']['code']['arguments']['data']['config']['disabled'] = true;
        }

        return $meta;
    }

    /**
     * Is the form editing a saved operator rather than creating one?
     *
     * READ OFF THE REQUEST, NOT OFF THE COLLECTION. `getMeta()` is called while
     * the form component prepares itself, which is before Magento's own
     * `Ui\Component\Form` adds the primary-key filter — so at this moment the
     * collection still holds EVERY operator, and "does it contain a saved row"
     * would answer yes on the new-operator screen too.
     *
     * The route's own parameter is unambiguous: `spartrak_pickup/operator/edit`
     * carries `operator_id` and `.../new` does not. It is correct on the
     * failed-save round trip as well, which redirects back to `edit` with the
     * id.
     */
    private function isExistingRecord(): bool
    {
        return (int) $this->request->getParam($this->getRequestFieldName()) > 0;
    }
}
