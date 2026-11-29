<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Price;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Spartrak\B2b\Model\Group\GroupCode;
use Spartrak\B2b\Model\Group\ManagedGroups;
use Spartrak\B2bPricing\Model\ResourceModel\Tier\CollectionFactory;
use Spartrak\B2bPricing\Model\Tier;

/**
 * Which customer groups are B2B, which audience each one buys as, and what
 * extra discount it carries.
 *
 *   B2B Company              → company,     0%
 *   B2B Company-gold         → company,    20%
 *   B2B Distributor          → distributor, 0%
 *   B2B Distributor-gold     → distributor,20%
 *
 * WHY IT IS CACHED
 * ================
 * The runtime projection asks "is this shopper's group a B2B one?" on every
 * product load and every product collection — including for retail shoppers,
 * who are the majority. That question must not cost a query. The answer is
 * two queries' worth of data, it is a handful of rows, and it only changes
 * when a tier is saved or deleted — so it is built once, cached, and dropped
 * by Observer\InvalidatePricing on exactly those two events.
 *
 * The in-memory copy on top matters as much: a category page loads one
 * collection and then renders thirty products, and a cache backend round trip
 * per product would undo the point of caching at all.
 *
 * WHY THE BASE GROUPS ARE LOOKED UP READ-ONLY
 * ===========================================
 * BaseGroups::idFor() CREATES a missing group, which is right for an admin
 * save and wrong for a storefront render — a cache miss on a busy page would
 * turn into a write. ManagedGroups::findByCode() just answers, and a missing
 * base group simply means no B2B pricing for it until an admin or the setup
 * patch puts it back.
 */
class AudienceGroups
{
    /**
     * Cleaned by Observer\InvalidatePricing. Not a registered cache type: a
     * cache type is a switch in the admin's Cache Management screen, and an
     * admin turning this one off would silently stop B2B pricing without any
     * hint as to why.
     */
    public const CACHE_TAG = 'SPARTRAK_B2B_PRICING';

    /**
     * The suffix is part of the key on purpose: the cached payload's SHAPE
     * has changed once already (tier_id was added for the exclusion check),
     * and an entry written by the previous deploy would otherwise be read
     * back missing a field nobody thought to default.
     */
    private const CACHE_KEY = 'spartrak_b2b_pricing_audience_groups_v2';

    /** @var array<int, array{audience: string, discount: float, tier_id: int|null}>|null */
    private ?array $map = null;

    public function __construct(
        private readonly ManagedGroups $managedGroups,
        private readonly CollectionFactory $tierCollectionFactory,
        private readonly CacheInterface $cache,
        private readonly SerializerInterface $serializer
    ) {
    }

    /**
     * @return array<int, array{audience: string, discount: float, tier_id: int|null}> keyed by customer group id
     */
    public function map(): array
    {
        if ($this->map !== null) {
            return $this->map;
        }

        $cached = $this->cache->load(self::CACHE_KEY);

        if (is_string($cached) && $cached !== '') {
            /** @var array<int, array{audience: string, discount: float, tier_id: int|null}> $decoded */
            $decoded = $this->serializer->unserialize($cached);
            // Array keys survive serialization as ints already, but a cache
            // written by a different serializer would hand back strings, and
            // every caller here looks up by an int group id.
            $this->map = array_combine(
                array_map('intval', array_keys($decoded)),
                array_values($decoded)
            );

            return $this->map;
        }

        $this->map = $this->build();
        $this->cache->save($this->serializer->serialize($this->map), self::CACHE_KEY, [self::CACHE_TAG]);

        return $this->map;
    }

    /**
     * What this group buys as, or null when it is not a B2B group at all —
     * which is the answer for every retail shopper, and the one that has to
     * be cheap.
     *
     * @return array{audience: string, discount: float, tier_id: int|null}|null
     */
    public function forGroup(int $groupId): ?array
    {
        return $this->map()[$groupId] ?? null;
    }

    /**
     * Every group that buys at this audience's prices: the base one and one
     * per active tier. This is what the index modifier restricts its UPDATE
     * to.
     *
     * @return int[]
     */
    public function groupIdsFor(string $accountType): array
    {
        $ids = [];

        foreach ($this->map() as $groupId => $info) {
            if ($info['audience'] === $accountType) {
                $ids[] = $groupId;
            }
        }

        return $ids;
    }

    public function flush(): void
    {
        $this->map = null;
        $this->cache->remove(self::CACHE_KEY);
    }

    /**
     * @return array<int, array{audience: string, discount: float, tier_id: int|null}>
     */
    private function build(): array
    {
        $map = [];

        foreach (Audience::all() as $accountType) {
            $baseGroupId = $this->managedGroups->findByCode(GroupCode::base($accountType));

            if ($baseGroupId !== null) {
                // No tier, so no discount and nothing to exclude from.
                $map[$baseGroupId] = ['audience' => $accountType, 'discount' => 0.0, 'tier_id' => null];
            }
        }

        $tiers = $this->tierCollectionFactory->create();
        $tiers->addActiveFilter();

        /** @var Tier $tier */
        foreach ($tiers as $tier) {
            foreach (Audience::all() as $accountType) {
                $groupId = $tier->getGroupIdFor($accountType);

                if ($groupId !== null) {
                    $map[$groupId] = [
                        'audience' => $accountType,
                        'discount' => $tier->getDiscountPercent(),
                        // Carried so the runtime projection can ask which
                        // products this tier does NOT discount without
                        // another lookup to find out which tier it is.
                        'tier_id' => (int) $tier->getId(),
                    ];
                }
            }
        }

        return $map;
    }
}
