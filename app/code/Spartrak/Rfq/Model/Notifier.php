<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\App\Area;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Framework\Translate\Inline\StateInterface;
use Magento\Framework\UrlInterface;
use Psr\Log\LoggerInterface;
use Spartrak\B2b\Model\Customer\AccountReader;
use Spartrak\B2b\Model\Customer\Attributes;

/**
 * The quotation emails.
 *
 * To the customer (Figma copy promises these): the request was received,
 * «هيوصلك إيميل أول ما عرض السعر يجهز» (ready), «هيوصلك إيميل لما نرد»
 * (negotiation answered). To the sales team (inferred, nothing to price
 * otherwise): a new request, a negotiation request, an acceptance and a
 * decline — one template, the event named in it.
 *
 * Templates and addresses are Stores › Configuration › Customers › B2B
 * Accounts › Requests for Quotation. A failed send is logged and never undoes
 * the action that triggered it.
 */
class Notifier
{
    public const SALES_NEW = 'new';
    public const SALES_NEGOTIATION = 'negotiation';
    public const SALES_ACCEPTED = 'accepted';
    public const SALES_DECLINED = 'declined';

    public function __construct(
        private readonly Config $config,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly AccountReader $accountReader,
        private readonly TransportBuilder $transportBuilder,
        private readonly StateInterface $inlineTranslation,
        private readonly UrlInterface $url,
        private readonly LoggerInterface $logger
    ) {
    }

    public function received(Request $request): void
    {
        $this->toCustomer($request, 'received', []);
    }

    public function ready(Request $request): void
    {
        $this->toCustomer($request, 'ready', []);
    }

    public function answered(Request $request, string $message): void
    {
        $this->toCustomer($request, 'answered', [
            'message' => $message,
            'coupon_code' => (string) $request->getCouponCode(),
            'has_coupon' => $request->getNegotiationOutcome() === Request::OUTCOME_COUPON,
        ]);
    }

    public function sales(Request $request, string $event, string $text = ''): void
    {
        $storeId = (int) $request->getData('store_id');
        $email = $this->config->salesEmail($storeId);
        $template = $this->config->template('sales', $storeId);

        if ($template === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $this->send($storeId, $template, $email, $email, [
            'increment_id' => $request->getIncrementId(),
            'event' => $event,
            'event_label' => (string) match ($event) {
                self::SALES_NEW => __('new request'),
                self::SALES_NEGOTIATION => __('better price requested'),
                self::SALES_ACCEPTED => __('accepted'),
                self::SALES_DECLINED => __('declined'),
                default => $event,
            },
            'text' => $text,
            'company_name' => $this->companyName($request),
        ]);
    }

    /**
     * @param array<string, mixed> $vars
     */
    private function toCustomer(Request $request, string $name, array $vars): void
    {
        $storeId = (int) $request->getData('store_id');
        $template = $this->config->template($name, $storeId);

        if ($template === '') {
            return;
        }

        try {
            $customer = $this->customerRepository->getById($request->getCustomerId());
        } catch (\Exception $e) {
            return;
        }

        // The business email from the application first, as Spartrak_B2b's
        // decision emails do: an account created by phone has only a
        // synthesized address.
        $email = (string) ($this->accountReader->value($customer, Attributes::BUSINESS_EMAIL) ?? $customer->getEmail());

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $customerName = trim($customer->getFirstname() . ' ' . $customer->getLastname());

        $this->send($storeId, $template, $email, $customerName !== '' ? $customerName : $email, $vars + [
            'customer_name' => $customerName !== '' ? $customerName : $email,
            'increment_id' => $request->getIncrementId(),
            'quote_url' => $this->url->getUrl('rfq/quote/view', ['id' => (int) $request->getId(), '_scope' => $storeId]),
        ]);
    }

    /**
     * @param array<string, mixed> $vars
     */
    private function send(int $storeId, string $template, string $email, string $name, array $vars): void
    {
        $this->inlineTranslation->suspend();

        try {
            $this->transportBuilder
                ->setTemplateIdentifier($template)
                ->setTemplateOptions(['area' => Area::AREA_FRONTEND, 'store' => $storeId])
                ->setTemplateVars($vars)
                ->setFromByScope($this->config->senderIdentity($storeId) ?: 'sales', $storeId)
                ->addTo($email, $name)
                ->getTransport()
                ->sendMessage();
        } catch (\Throwable $e) {
            $this->logger->error('Spartrak_Rfq: could not send ' . $template . ' to ' . $email, ['exception' => $e]);
        } finally {
            $this->inlineTranslation->resume();
        }
    }

    private function companyName(Request $request): string
    {
        try {
            $customer = $this->customerRepository->getById($request->getCustomerId());
        } catch (\Exception $e) {
            return '';
        }

        return (string) $this->accountReader->value($customer, Attributes::COMPANY_NAME);
    }
}
