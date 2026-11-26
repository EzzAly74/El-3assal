<?php
/**
 * Spartrak_OrderNotification — emails the store's team when an order is placed.
 *
 *   Stores > Configuration > Sales > Sales Emails > SpareTrak New Order Alert
 *       on/off, the recipient address (validated server-side), the sender and
 *       the template.
 *
 * Sent by cron, never inside the checkout request. See README.md.
 */

\Magento\Framework\Component\ComponentRegistrar::register(
    \Magento\Framework\Component\ComponentRegistrar::MODULE,
    'Spartrak_OrderNotification',
    __DIR__
);
