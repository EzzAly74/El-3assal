<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\OrderNotification\Model;

use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Framework\Translate\Inline\StateInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Address as OrderAddress;
use Magento\Sales\Model\Order\Address\Renderer as AddressRenderer;
use Magento\Sales\Model\Order\Payment;
use Magento\Store\Model\ScopeInterface;

/**
 * Sends ONE order's staff alert.
 *
 * LANGUAGE. The template is rendered for the ORDER's store view, through
 * Magento's own email pipeline, which emulates that store's design and locale
 * while it renders — so an order from the Arabic store produces an Arabic,
 * right-to-left email and an order from the English store an English one,
 * even though cron runs in neither. `direction` is passed for the markup's
 * dir attribute; the {{trans}} strings come from this module's i18n.
 *
 * The order items table is Magento's own `sales_email_order_items` layout, the
 * same one the customer's confirmation uses, so it shows exactly what the
 * customer bought, with options, in the store's currency.
 */
class AlertSender
{
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly Config $config,
        private readonly RecipientAddress $recipientAddress,
        private readonly TransportBuilder $transportBuilder,
        private readonly StateInterface $inlineTranslation,
        private readonly AddressRenderer $addressRenderer,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * @return bool false when the alert is switched off for the order's store
     *              (nothing to do, not an error)
     * @throws LocalizedException|\Exception when the email cannot be sent
     */
    public function send(int $orderId): bool
    {
        $order = $this->orderRepository->get($orderId);

        if (!$order instanceof Order) {
            throw new LocalizedException(__('Order %1 could not be loaded.', $orderId));
        }

        $storeId = (int) $order->getStoreId();

        if (!$this->config->isEnabled($storeId)) {
            return false;
        }

        // Re-checked here as well as on save: a value written straight into
        // core_config_data never went through the admin form.
        $recipient = $this->recipientAddress->normalise($this->config->getRecipient($storeId));

        $this->inlineTranslation->suspend();

        try {
            $this->transportBuilder
                ->setTemplateIdentifier($this->config->getTemplateId($storeId))
                ->setTemplateOptions(['area' => Area::AREA_FRONTEND, 'store' => $storeId])
                ->setTemplateVars($this->variables($order, $storeId))
                ->setFromByScope($this->config->getIdentity($storeId), $storeId)
                ->addTo($recipient)
                ->getTransport()
                ->sendMessage();
        } finally {
            $this->inlineTranslation->resume();
        }

        return true;
    }

    /**
     * Plain values only: the template reads them with strict-mode `var`
     * directives, which cannot call methods on the order.
     *
     * @return array<string, mixed>
     */
    private function variables(Order $order, int $storeId): array
    {
        $billing = $order->getBillingAddress();
        $shipping = $order->getShippingAddress();
        $locale = (string) $this->scopeConfig->getValue('general/locale/code', ScopeInterface::SCOPE_STORE, $storeId);
        $customerName = trim((string) $order->getCustomerName());
        $rtl = str_starts_with(strtolower($locale), 'ar');

        return [
            'order' => $order,
            'order_id' => (int) $order->getId(),
            'store' => $order->getStore(),
            'direction' => $rtl ? 'rtl' : 'ltr',
            // Physical, not `start`: Outlook's renderer ignores logical values.
            'align' => $rtl ? 'right' : 'left',
            'formattedShippingAddress' => $shipping instanceof OrderAddress
                ? (string) $this->addressRenderer->format($shipping, 'html')
                : '',
            'formattedBillingAddress' => $billing instanceof OrderAddress
                ? (string) $this->addressRenderer->format($billing, 'html')
                : '',
            'alert' => [
                'increment_id' => (string) $order->getIncrementId(),
                'created_at' => (string) $order->getCreatedAtFormatted(\IntlDateFormatter::MEDIUM),
                'customer_name' => $customerName !== '' ? $customerName : (string) __('Guest'),
                'customer_email' => (string) $order->getCustomerEmail(),
                'customer_phone' => (string) ($billing?->getTelephone() ?: $shipping?->getTelephone() ?: ''),
                'is_guest' => (bool) $order->getCustomerIsGuest(),
                'grand_total' => (string) $order->formatPriceTxt((float) $order->getGrandTotal()),
                'item_count' => (string) (float) $order->getTotalQtyOrdered(),
                'payment_method' => $this->paymentTitle($order),
                'shipping_method' => (string) $order->getShippingDescription(),
                'status' => (string) $order->getStatusLabel(),
                'is_not_virtual' => !$order->getIsVirtual(),
            ],
        ];
    }

    private function paymentTitle(Order $order): string
    {
        $payment = $order->getPayment();

        if (!$payment instanceof Payment) {
            return '';
        }

        try {
            return (string) $payment->getMethodInstance()->getTitle();
        } catch (\Exception $exception) {
            // A payment method disabled since the order was placed still has
            // the title it was sold under.
            $info = (array) $payment->getAdditionalInformation();

            return (string) ($info['method_title'] ?? $payment->getMethod());
        }
    }
}
