<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Controller\Adminhtml\Operator;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Phrase;
use Spartrak\PickupLocation\Controller\Adminhtml\AbstractSave;
use Spartrak\PickupLocation\Model\Operator;
use Spartrak\PickupLocation\Model\OperatorFactory;
use Spartrak\PickupLocation\Model\OperatorRepository;
use Spartrak\PickupLocation\Model\ResourceModel\Operator\CollectionFactory;

class Save extends AbstractSave
{
    public const ADMIN_RESOURCE = 'Spartrak_PickupLocation::operator';

    public function __construct(
        Context $context,
        DataPersistorInterface $dataPersistor,
        private readonly OperatorRepository $repository,
        private readonly OperatorFactory $factory,
        // For the duplicate-code check alone — the repository answers by id,
        // and this question is by code. See rejectDuplicateCode().
        private readonly CollectionFactory $collectionFactory
    ) {
        parent::__construct($context, $dataPersistor);
    }

    protected function idField(): string
    {
        return 'operator_id';
    }

    protected function persistorKey(): string
    {
        return 'spartrak_pickup_operator';
    }

    protected function loadOrCreate(int $entityId): AbstractModel
    {
        return $entityId > 0
            ? $this->repository->getById($entityId)
            : $this->factory->create();
    }

    protected function persist(AbstractModel $entity): void
    {
        /** @var Operator $entity */
        $this->repository->save($entity);
    }

    /**
     * @param array<string, mixed> $data
     * @throws LocalizedException
     */
    protected function validate(array $data): void
    {
        $this->requireField($data, 'code', __('operator code'));
        $this->requireField($data, 'name_ar', __('operator name in Arabic'));

        // The code is a STABLE IDENTIFIER, not a label: it is unique by schema
        // and the storefront filter round-trips it. Restricting the character
        // set here turns a database integrity error into a sentence an admin
        // can act on, and keeps the value safe to use in a URL or a CSS hook.
        $code = trim((string) ($data['code'] ?? ''));

        if (!preg_match('/^[a-z0-9_]+$/', $code)) {
            throw new LocalizedException(
                __('The operator code may contain only lowercase letters, numbers and underscores.')
            );
        }

        $this->rejectChangedCode($data, $code);
        $this->rejectDuplicateCode($data, $code);
    }

    /**
     * The code is fixed once the operator exists.
     *
     * ===========================================================================
     * WHY AN IDENTIFIER STOPS BEING EDITABLE
     * ===========================================================================
     * `code` is what the storefront's depot filter round-trips and what a
     * merchant uses to refer to one transport network rather than another.
     * Changing it breaks a saved link silently — the filter simply stops
     * matching, with nothing on screen to explain it — and there is no
     * migration for a value that other systems may already be holding.
     *
     * The two NAME fields are the labels, and renaming is what an admin
     * actually wants when they reach for this field. Model\Operator\DataProvider
     * disables the input on an existing row so they are not invited to type
     * into it; a disabled input is simply not posted, so this method catches
     * both the hand-crafted POST and any future form that forgets.
     *
     * @param array<string, mixed> $data
     * @throws LocalizedException
     */
    private function rejectChangedCode(array $data, string $code): void
    {
        $operatorId = (int) ($data['operator_id'] ?? 0);

        if ($operatorId <= 0) {
            return;
        }

        $current = trim((string) $this->repository->getById($operatorId)->getData('code'));

        if ($current !== '' && $current !== $code) {
            throw new LocalizedException(
                __(
                    'The operator code cannot be changed once the operator has been saved. '
                    . 'It is "%1", and the storefront filter and the order rules identify this '
                    . 'network by it. Edit the Arabic or English name instead.',
                    $current
                )
            );
        }
    }

    /**
     * No two operators may share a code.
     *
     * The schema already refuses it — `SPARTRAK_PICKUP_OPERATOR_CODE` is a
     * unique index — but a constraint violation reaches the admin as
     * "Something went wrong while saving the operator", which names neither the
     * field nor the operator already holding the value. Asking first turns it
     * into an instruction.
     *
     * The uniqueness itself is NOT enforced here: the index is, and stays, the
     * authority. This check exists to produce the sentence, and it excludes the
     * row being edited so re-saving an operator without touching its code is
     * not refused by its own value.
     *
     * @param array<string, mixed> $data
     * @throws LocalizedException
     */
    private function rejectDuplicateCode(array $data, string $code): void
    {
        $operatorId = (int) ($data['operator_id'] ?? 0);

        $collection = $this->collectionFactory->create()
            ->addFieldToFilter('code', $code)
            ->setPageSize(1);

        if ($operatorId > 0) {
            $collection->addFieldToFilter('operator_id', ['neq' => $operatorId]);
        }

        /** @var Operator|false $clash */
        $clash = $collection->getFirstItem();

        if ($clash && (int) $clash->getId() > 0) {
            throw new LocalizedException(
                __(
                    'The operator code "%1" is already used by "%2". Every transport operator '
                    . 'needs a code of its own, because it is what identifies the network.',
                    $code,
                    (string) ($clash->getData('name_ar') ?: $clash->getData('name_en') ?: $code)
                )
            );
        }
    }

    protected function successMessage(): Phrase
    {
        return __('The operator has been saved.');
    }

    protected function failureMessage(): Phrase
    {
        return __('Something went wrong while saving the operator.');
    }
}
