<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Block\Adminhtml\Customer\Edit;

use Magento\Backend\Block\Widget\Context;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Block\Adminhtml\Edit\GenericButton;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Registry;
use Spartrak\B2b\Model\Customer\AccountReader;

/**
 * Shared plumbing for the Approve and Reject buttons on the customer page.
 *
 * WHY THE DECISION LIVES HERE AND NOT IN THE APPLICATION GRID
 * ===========================================================
 * Approving sets what this customer pays for 8,908 SKUs. That call is made
 * while reading the tax number, the commercial register and the order history
 * — all of which are on this page. The grid's job is to show who is waiting;
 * the decision belongs where the evidence is.
 */
abstract class ReviewButton extends GenericButton
{
    private AuthorizationInterface $authorization;

    public function __construct(
        Context $context,
        Registry $registry,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly AccountReader $accountReader
    ) {
        parent::__construct($context, $registry);
        $this->authorization = $context->getAuthorization();
    }

    /**
     * The customer being edited, but only when they are a B2B applicant and
     * the admin is allowed to decide. Null means "render no button" — which
     * is the right answer on the New Customer page, on a retail customer, and
     * for a role without the review permission.
     */
    protected function applicant(): ?CustomerInterface
    {
        if (!$this->authorization->isAllowed('Spartrak_B2b::review')) {
            return null;
        }

        $customerId = (int) $this->getCustomerId();
        if ($customerId <= 0) {
            return null;
        }

        try {
            $customer = $this->customerRepository->getById($customerId);
        } catch (NoSuchEntityException | LocalizedException $e) {
            return null;
        }

        // Submitted only: a draft has nothing to decide yet (ApplicationStatus).
        return $this->accountReader->isSubmitted($customer) ? $customer : null;
    }

    protected function accountReader(): AccountReader
    {
        return $this->accountReader;
    }

    /**
     * @return array<string, mixed>
     */
    protected function mageInit(string $route, int $customerId, array $config): array
    {
        return [
            'mage-init' => [
                'Spartrak_B2b/js/review-action' => array_merge(
                    [
                        'url' => $this->getUrl($route, ['customer_id' => $customerId]),
                        'customerId' => $customerId,
                    ],
                    $config
                ),
            ],
        ];
    }
}
