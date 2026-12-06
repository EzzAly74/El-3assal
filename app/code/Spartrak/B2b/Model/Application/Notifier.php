<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Application;

use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\App\Area;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Framework\Translate\Inline\StateInterface;
use Magento\Framework\Url as FrontendUrl;
use Psr\Log\LoggerInterface;
use Spartrak\B2b\Model\Config;
use Spartrak\B2b\Model\Customer\AccountReader;
use Spartrak\B2b\Model\Customer\Attributes;

/**
 * Tells an applicant what the admin decided.
 *
 * WHY A FAILED EMAIL NEVER FAILS THE DECISION
 * ===========================================
 * The approval is the thing with consequences — it is what changes the
 * customer's group and therefore what they pay. An SMTP timeout must not undo
 * it, and must not leave an admin staring at an error on a screen where the
 * work actually succeeded. Every send is therefore wrapped and logged, and the
 * caller is told nothing. If mail is broken, the log says so and the admin can
 * tell the customer by phone; the pricing is already right either way.
 *
 * The template is rendered in the FRONTEND area and in the customer's own
 * store, so an Arabic customer gets the Arabic template body through the same
 * i18n files as the rest of the storefront. Rendering it in the admin area —
 * the default when an email is sent from an admin controller — would give the
 * applicant whatever language the admin happens to work in.
 */
class Notifier
{
    public function __construct(
        private readonly Config $config,
        private readonly AccountReader $accountReader,
        private readonly TransportBuilder $transportBuilder,
        private readonly StateInterface $inlineTranslation,
        private readonly FrontendUrl $frontendUrl,
        private readonly LoggerInterface $logger
    ) {
    }

    public function approved(CustomerInterface $customer): void
    {
        $storeId = (int) $customer->getStoreId();

        $this->send(
            $customer,
            $this->config->approvedTemplate($storeId),
            ['reason' => '']
        );
    }

    /**
     * "Reject": refused for good. The reason is required (Reviewer::decline())
     * and is the point of the email.
     */
    public function rejected(CustomerInterface $customer, string $reason): void
    {
        $storeId = (int) $customer->getStoreId();

        $this->send(
            $customer,
            $this->config->rejectedTemplate($storeId),
            ['reason' => $reason]
        );
    }

    /**
     * "Request changes": the admin's per-field and per-document notes, one per
     * line, and a link to the page where the applicant edits them.
     */
    public function changesRequested(CustomerInterface $customer, string $notes): void
    {
        $storeId = (int) $customer->getStoreId();

        $this->send(
            $customer,
            $this->config->changesTemplate($storeId),
            [
                'notes' => $notes,
                'account_url' => $this->frontendUrl->setScope($storeId)->getUrl(
                    'business/account',
                    ['_scope' => $storeId, '_nosid' => true, '_secure' => true]
                ),
            ]
        );
    }

    /**
     * @param array<string, string> $extraVars
     */
    private function send(CustomerInterface $customer, string $template, array $extraVars): void
    {
        $storeId = (int) $customer->getStoreId();

        if (!$this->config->isNotificationEnabled($storeId) || $template === '') {
            return;
        }

        // The business email from the application (Step 3, "البريد الإلكتروني
        // للنشاط") first: it is the address the applicant gave for exactly
        // this, and the received page promises the decision by email. An
        // account created by phone has only a synthesized address, so the
        // account email is the fallback, not the default.
        $email = (string) ($this->accountReader->value($customer, Attributes::BUSINESS_EMAIL)
            ?? $customer->getEmail());
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            // Spartrak_CustomerAuth signs shoppers in by phone and gives
            // accounts without an address a placeholder email. There is
            // nowhere to send to, and that is not an error worth logging on
            // every approval.
            return;
        }

        $name = trim($customer->getFirstname() . ' ' . $customer->getLastname());

        $vars = array_merge(
            [
                'customer_name' => $name !== '' ? $name : $email,
                'company_name' => (string) $this->accountReader->value($customer, Attributes::COMPANY_NAME),
            ],
            $extraVars
        );

        $this->inlineTranslation->suspend();

        try {
            $transport = $this->transportBuilder
                ->setTemplateIdentifier($template)
                ->setTemplateOptions(['area' => Area::AREA_FRONTEND, 'store' => $storeId])
                ->setTemplateVars($vars)
                ->setFromByScope($this->config->senderIdentity($storeId), $storeId)
                ->addTo($email, $vars['customer_name'])
                ->getTransport();

            $transport->sendMessage();
        } catch (\Throwable $e) {
            $this->logger->error(
                'Spartrak_B2b: could not send the B2B application notice to ' . $email,
                ['exception' => $e]
            );
        } finally {
            $this->inlineTranslation->resume();
        }
    }
}
