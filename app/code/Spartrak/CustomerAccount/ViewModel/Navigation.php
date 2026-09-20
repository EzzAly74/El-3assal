<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\CustomerAccount\ViewModel;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\Phrase;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Sales\Model\Order\Config as OrderConfig;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactoryInterface;
use Magento\Wishlist\Helper\Data as WishlistHelper;

/**
 * The counts in the account rail's badges — Figma 562:11010.
 *
 * ===========================================================================
 * TWO ROWS CARRY A NUMBER, AND ONLY ONE OF THEM DID
 * ===========================================================================
 * REPORTED DEFECT: `مفضلاتي` had no badge. Figma gives one to `طلباتي` AND to
 * `مفضلاتي` (562:11007 is the counted variant of the row component, used
 * twice), and this class could only answer the first — `hasOrders()` /
 * `getOrderCount()` were named for the one thing they counted, and the link
 * template hardcoded that pair.
 *
 * So the badge is now asked for BY KIND. Adding a third counted row is a layout
 * argument and a branch here, not a second copy of the badge markup.
 *
 * ===========================================================================
 * EACH COUNT ASKS THE PAGE ITS ROW LINKS TO
 * ===========================================================================
 * A badge sits directly above a link, so a shopper reading "4" and then finding
 * three rows has been lied to. Both counts therefore come from the same source
 * the destination page itself uses:
 *
 *   orders    the customer's order collection narrowed to
 *             Config::getVisibleOnFrontStatuses(), which is exactly what core's
 *             history block lists — asked for `getSize()` (a COUNT(*) against
 *             the same filtered select) rather than for the rows, so nothing is
 *             hydrated to produce a number.
 *
 *   wishlist  Magento\Wishlist\Helper\Data::getItemCount(), the platform's own
 *             @api answer and the number its header link already shows. It
 *             honours both settings that change what "how many" means —
 *             `wishlist/wishlist_link/use_qty` and whether out-of-stock items
 *             are displayed — and it is session-cached and invalidated by
 *             core's own observers. Counting the item collection here instead
 *             would be a second opinion that disagrees with the header on any
 *             store that changed either setting.
 *
 * ===========================================================================
 * WHY THE COUNTS ARE MEMOISED
 * ===========================================================================
 * The sidebar renders on EVERY account page, and a template is free to ask
 * twice (the mobile tab strip and the desktop rail are two renders of the same
 * nav on the same page, see the theme's account/navigation.phtml). One query
 * per request either way.
 *
 * ===========================================================================
 * WHY THERE IS NO CACHE
 * ===========================================================================
 * Account pages are private: `customer_account` is served with the page cache
 * off for logged-in customers, so there is no shared cache entry this could
 * poison, and a per-customer cache tag invalidated on every order placement
 * would cost more to maintain than the COUNT it saves.
 */
class Navigation implements ArgumentInterface
{
    /**
     * The kinds a rail row may ask for, and the noun a screen reader hears
     * after the number.
     *
     * The badge is a bare digit on screen, which says nothing on its own to
     * somebody who cannot see which row it is attached to — so each kind
     * carries the word that completes it (CLAUDE.md §15).
     */
    public const KIND_ORDERS = 'orders';
    public const KIND_WISHLIST = 'wishlist';

    private ?int $orderCount = null;

    private ?int $wishlistCount = null;

    public function __construct(
        private readonly CustomerSession $customerSession,
        private readonly CollectionFactoryInterface $orderCollectionFactory,
        private readonly OrderConfig $orderConfig,
        private readonly WishlistHelper $wishlistHelper
    ) {
    }

    /**
     * The badge for one rail row, or null when there is nothing to show.
     *
     * NULL RATHER THAN ZERO, for both kinds. Figma draws no empty badge — a
     * customer with no orders gets the plain row — and the decision is stated
     * once, here, rather than as a bare `> 0` in markup.
     *
     * An unknown kind is also null: a link declared with a badge nobody counts
     * renders as a plain row instead of fatalling on an account page.
     *
     * @return array{count: int, label: Phrase}|null
     */
    public function getBadge(string $kind): ?array
    {
        $count = match ($kind) {
            self::KIND_ORDERS => $this->getOrderCount(),
            self::KIND_WISHLIST => $this->getWishlistCount(),
            default => 0,
        };

        if ($count <= 0) {
            return null;
        }

        return [
            'count' => $count,
            'label' => match ($kind) {
                self::KIND_WISHLIST => __('items in your wishlist'),
                default => __('orders'),
            },
        ];
    }

    /**
     * How many of this customer's orders the storefront is willing to show.
     *
     * Zero for a guest — which cannot normally reach an account page, but the
     * badge must not fatal if one somehow does.
     */
    public function getOrderCount(): int
    {
        if ($this->orderCount !== null) {
            return $this->orderCount;
        }

        $customerId = $this->customerSession->getCustomerId();

        if (!$customerId) {
            return $this->orderCount = 0;
        }

        $this->orderCount = (int) $this->orderCollectionFactory
            ->create((int) $customerId)
            ->addFieldToFilter('status', ['in' => $this->orderConfig->getVisibleOnFrontStatuses()])
            ->getSize();

        return $this->orderCount;
    }

    /**
     * How many items are in this customer's wishlist — the same number the
     * header's own wishlist link shows. See the class header.
     */
    public function getWishlistCount(): int
    {
        if ($this->wishlistCount !== null) {
            return $this->wishlistCount;
        }

        if (!$this->customerSession->getCustomerId()) {
            return $this->wishlistCount = 0;
        }

        return $this->wishlistCount = (int) $this->wishlistHelper->getItemCount();
    }

    /**
     * Kept because the orders badge is the one this class launched with and
     * other templates may still ask. `getBadge()` is what the rail uses.
     */
    public function hasOrders(): bool
    {
        return $this->getOrderCount() > 0;
    }
}
