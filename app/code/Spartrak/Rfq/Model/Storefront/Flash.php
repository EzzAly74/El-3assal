<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model\Storefront;

use Magento\Customer\Model\Session as CustomerSession;

/**
 * One-time notes from a POST to the page it redirects to:
 *
 *   SENT       the A3 «تم إرسال طلبك» dialog on the request form
 *   ACCEPTED   the C1 «وافقت على عرض السعر Q-1045» alert on the cart
 *   NOTE       the note a failed upload kept, so it is not typed again
 *
 * Read once, then gone: a reload does not show the dialog or the alert again.
 */
class Flash
{
    public const SENT = 'spartrak_rfq_sent';
    public const ACCEPTED = 'spartrak_rfq_accepted';
    public const NOTE = 'spartrak_rfq_note';

    public function __construct(
        private readonly CustomerSession $customerSession
    ) {
    }

    public function remember(string $key, string $value): void
    {
        $this->customerSession->setData($key, $value);
    }

    public function consume(string $key): string
    {
        return (string) $this->customerSession->getData($key, true);
    }
}
