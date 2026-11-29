<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Block\Adminhtml\Customer\Edit;

use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;
use Spartrak\B2b\Model\ApplicationStatus;

class ApproveButton extends ReviewButton implements ButtonProviderInterface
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

        if ($this->accountReader()->status($customer) === ApplicationStatus::APPROVED) {
            return [];
        }

        $customerId = (int) $customer->getId();

        return [
            'label' => __('Approve B2B Account'),
            'class' => 'primary',
            'sort_order' => 15,
            'data_attribute' => $this->mageInit(
                'spartrak_b2b/application/approve',
                $customerId,
                [
                    'mode' => 'approve',
                    'title' => (string) __('Approve this business account'),
                    'message' => (string) __(
                        'Business prices apply to this customer from the moment you approve. '
                        . 'They are emailed the decision.'
                    ),
                ]
            ),
        ];
    }
}
