<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Controller\Adminhtml\Tier;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Spartrak\B2bPricing\Model\AssignmentMode;
use Spartrak\B2bPricing\Model\Tier\Exclusions;
use Spartrak\B2bPricing\Model\TierFactory;
use Spartrak\B2bPricing\Model\TierRepository;

/**
 * Saves a tier.
 *
 * HttpPostActionInterface is not decoration: it is what makes Magento enforce
 * CSRF on this route. A state-changing admin action that accepts GET is a
 * one-click-attack surface (CLAUDE.md §17).
 *
 * The validation itself lives in Model\Tier\Validator, behind the repository,
 * so the recalculation cron and any future import are held to the same rules
 * as this form.
 */
class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Spartrak_B2bPricing::tiers';

    private const PERSIST_KEY = 'spartrak_b2bpricing_tier';

    public function __construct(
        Context $context,
        private readonly TierRepository $tierRepository,
        private readonly TierFactory $tierFactory,
        private readonly Exclusions $exclusions,
        private readonly DataPersistorInterface $dataPersistor
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        $redirect = $this->resultRedirectFactory->create();
        $data = $this->getRequest()->getPostValue();

        if (!$data) {
            return $redirect->setPath('*/*/');
        }

        $tierId = (int) ($data['tier_id'] ?? 0);

        try {
            $tier = $tierId > 0
                ? $this->tierRepository->getById($tierId)
                : $this->tierFactory->create();

            // A new record must not inherit an empty string as its id — that
            // would make the resource model try to UPDATE a row that is not
            // there and silently save nothing.
            if ($tierId <= 0) {
                unset($data['tier_id']);
            }

            // The group ids are provisioned, never posted. Accepting them
            // from the form would let a crafted request point a tier at the
            // retail group and hand every member a 30% discount on retail
            // prices.
            unset($data['group_company_id'], $data['group_distributor_id']);

            // Two link tables, not columns — pulled out before the entity is
            // filled so they cannot land in the tier row as stray data.
            $excludedCategoryIds = $data['excluded_category_ids'] ?? [];
            $excludedSkus = $this->parseSkus((string) ($data['excluded_skus'] ?? ''));
            unset($data['excluded_category_ids'], $data['excluded_skus']);

            $tier->addData($this->normalise($data));
            $this->tierRepository->save($tier);

            // After the save, because a new tier has no id until then. A
            // rejected SKU therefore leaves the tier's other edits saved and
            // the exclusion set untouched — Exclusions::save() resolves
            // every SKU before it writes anything, so the set is never left
            // half-applied.
            $this->exclusions->save(
                (int) $tier->getId(),
                is_array($excludedCategoryIds) ? $excludedCategoryIds : [],
                $excludedSkus
            );

            $this->messageManager->addSuccessMessage(__('The tier has been saved.'));
            $this->dataPersistor->clear(self::PERSIST_KEY);

            if ($this->getRequest()->getParam('back')) {
                return $redirect->setPath('*/*/edit', ['tier_id' => $tier->getId()]);
            }

            return $redirect->setPath('*/*/');
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Exception $exception) {
            $this->messageManager->addExceptionMessage(
                $exception,
                __('Something went wrong while saving the tier.')
            );
        }

        // Hands the rejected input back to the form so a validation error
        // does not cost the admin everything they typed.
        $this->dataPersistor->set(self::PERSIST_KEY, $data);

        return $tierId > 0
            ? $redirect->setPath('*/*/edit', ['tier_id' => $tierId])
            : $redirect->setPath('*/*/new');
    }

    /**
     * Turn form input into column values.
     *
     * Two things the form cannot express and the database must not store:
     *
     *   - an empty text input arrives as '', and '' in a DECIMAL column
     *     becomes 0.0000 — so "no upper bound" would silently become "up to
     *     zero", and the top tier would match nobody;
     *   - a tier switched from automatic back to manual keeps whatever bounds
     *     were last typed. They are no longer true of the tier, and leaving
     *     them would make the overlap validation refuse an unrelated tier
     *     later for a range nothing uses.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function normalise(array $data): array
    {
        $isAutomatic = ($data['assignment_mode'] ?? '') === AssignmentMode::AUTOMATIC;

        foreach (['qualify_from', 'qualify_to'] as $bound) {
            $value = $data[$bound] ?? null;

            $data[$bound] = (!$isAutomatic || $value === null || trim((string) $value) === '')
                ? null
                : $value;
        }

        if (isset($data['code'])) {
            $data['code'] = strtolower(trim((string) $data['code']));
        }

        return $data;
    }

    /**
     * Newlines OR commas, because both are what an admin actually produces:
     * a column pasted out of the product spreadsheet arrives one per line,
     * and a list typed by hand arrives comma-separated.
     *
     * @return string[]
     */
    private function parseSkus(string $raw): array
    {
        $parts = preg_split('/[\r\n,;]+/', $raw) ?: [];

        return array_values(array_filter(
            array_map('trim', $parts),
            static fn (string $sku): bool => $sku !== ''
        ));
    }
}
