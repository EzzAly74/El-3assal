<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Controller\Account;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Psr\Log\LoggerInterface;
use Spartrak\B2b\Model\Application\Cancellation;
use Spartrak\B2bStorefront\Controller\AbstractApplicationAction;
use Spartrak\B2bStorefront\Model\ApplicationState;
use Spartrak\B2bStorefront\Model\GroupChangeSync;

/**
 * "الغي حساب الأعمال" in the confirm dialog (Figma 1605:110523).
 *
 * After the domain cancels the account, the customer's own session is brought
 * in line: the group (GroupChangeSync), the header's "joined" flag — so the
 * "انضم كموزع أو كشركة" button is back on the next render, as 3b shows — and a
 * one-time note that makes the next page open the "اتلغى حساب الأعمال" dialog.
 *
 * The response only says where to go; the page reloads, because every price
 * on it is now wrong. The private sections are invalidated by
 * etc/frontend/sections.xml.
 */
class Cancel extends AbstractApplicationAction implements HttpPostActionInterface
{
    public function __construct(
        Context $context,
        JsonFactory $jsonFactory,
        CustomerSession $customerSession,
        CustomerRepositoryInterface $customerRepository,
        LoggerInterface $logger,
        private readonly Cancellation $cancellation,
        private readonly ApplicationState $applicationState,
        private readonly GroupChangeSync $groupChangeSync
    ) {
        parent::__construct($context, $jsonFactory, $customerSession, $customerRepository, $logger);
    }

    protected function handle(CustomerInterface $customer): array
    {
        $saved = $this->cancellation->cancel($customer);

        $this->groupChangeSync->apply($saved);
        $this->applicationState->remember($saved);
        $this->applicationState->markCancelled();

        return ['redirect' => $this->_url->getUrl('business/account', ['_secure' => true])];
    }
}
