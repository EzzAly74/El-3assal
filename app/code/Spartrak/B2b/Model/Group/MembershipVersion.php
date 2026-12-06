<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Group;

use Magento\Framework\App\CacheInterface;

/**
 * One token that changes whenever any customer moves to another customer
 * group — an approval, a rejection, a tier assignment, the tier
 * recalculation, an admin edit.
 *
 * WHY IT EXISTS
 * =============
 * A shopper's group lives in two places Magento only refreshes at sign-in:
 * the session, and the `X-Magento-Vary` cookie that picks their copy of a
 * page out of the full-page cache. A distributor approved while signed in
 * kept seeing retail prices until they signed out and in again.
 *
 * The storefront (Spartrak_B2bStorefront) remembers, in a cookie, the token
 * each browser was last served under. A browser carrying an older token gets
 * one freshly rendered page, its session is re-read, and the token is renewed.
 * Telling WHICH customer changed would need the session on every cached page
 * view; one global token answers the only question that matters per request
 * — "could this browser be out of date?" — from a single cache read.
 *
 * WHY THE CACHE AND NOT THE DATABASE
 * ==================================
 * It is read on every page view that carries a vary cookie, cached hits
 * included, so it has to cost one key lookup. It is saved untagged with a
 * long lifetime, so `cache:clean` of any type leaves it alone; a full
 * `cache:flush` loses it, and the fresh token issued then costs nothing
 * extra, because that flush has just emptied the page cache as well.
 */
class MembershipVersion
{
    private const CACHE_KEY = 'spartrak_customer_group_membership_version';

    /** A year: long enough never to be what expires it. */
    private const LIFETIME = 31536000;

    /** Held for the request, so one page compares and renews the same value. */
    private ?string $current = null;

    public function __construct(
        private readonly CacheInterface $cache
    ) {
    }

    public function current(): string
    {
        if ($this->current !== null) {
            return $this->current;
        }

        $stored = $this->cache->load(self::CACHE_KEY);

        if (is_string($stored) && $stored !== '') {
            return $this->current = $stored;
        }

        return $this->bump();
    }

    /**
     * Call after a customer's group has changed. Idempotent in effect: two
     * bumps in a row cost every browser the same single fresh page as one.
     */
    public function bump(): string
    {
        $this->current = bin2hex(random_bytes(8));
        $this->cache->save($this->current, self::CACHE_KEY, [], self::LIFETIME);

        return $this->current;
    }
}
