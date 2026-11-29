<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Block\Adminhtml\Customer\Edit;

use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;
use Spartrak\B2b\Model\ApplicationStatus;

class RejectButton extends ReviewButton implements ButtonProviderInterface
{
    /**
     * @inheritDoc
     */
    public function getButtonData(): array
    {
        $customer = $this->applicant();
        if ($customer === null) {
            return [];
        }

        if ($this->accountReader()->status($customer) === ApplicationStatus::REJECTED) {
            return [];
        }

        $customerId = (int) $customer->getId();
        $isApproved = $this->accountReader()->status($customer) === ApplicationStatus::APPROVED;

        return [
            // An approved account that is being rejected is a revocation, not
            // a refusal, and saying so stops an admin wondering whether they
            // are about to delete something.
            'label' => $isApproved ? __('Revoke B2B Account') : __('Reject Application'),
            'class' => 'secondary',
            'sort_order' => 16,
            'data_attribute' => $this->mageInit(
                'spartrak_b2b/application/reject',
                $customerId,
                [
                    'mode' => 'reject',
                    'title' => $isApproved
                        ? (string) __('Revoke this business account')
                        : (string) __('Reject this application'),
                    'message' => (string) __(
                        'The customer keeps their account and shops at retail prices. '
                        . 'Give a reason — it is saved on the record and sent to them.'
                    ),
                ]
            ),
        ];
    }
}
