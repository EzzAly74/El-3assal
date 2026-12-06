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

        if (!$isApproved) {
            // A pending application is decided on the review page, where the
            // reasons can be attached to the exact field or document
            // (Controller\Adminhtml\Application\Review). A plain link: the
            // page itself changes nothing.
            return [
                'label' => __('Review Application'),
                'class' => 'secondary',
                'sort_order' => 16,
                'on_click' => sprintf(
                    "location.href = '%s';",
                    $this->getUrl('spartrak_b2b/application/review', ['id' => $customerId])
                ),
            ];
        }

        return [
            // An approved account that is being rejected is a revocation, not
            // a refusal, and saying so stops an admin wondering whether they
            // are about to delete something. The customer then sees the
            // "needs changes" page with this reason as its bullet list.
            'label' => __('Revoke B2B Account'),
            'class' => 'secondary',
            'sort_order' => 16,
            'data_attribute' => $this->mageInit(
                'spartrak_b2b/application/reject',
                $customerId,
                [
                    'mode' => 'reject',
                    'title' => (string) __('Revoke this business account'),
                    'message' => (string) __(
                        'The customer keeps their account and shops at retail prices. '
                        . 'Give a reason — it is saved on the record and sent to them.'
                    ),
                ]
            ),
        ];
    }
}
