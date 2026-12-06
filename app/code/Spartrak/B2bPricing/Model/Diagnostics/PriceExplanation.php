<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Model\Diagnostics;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Indexer\Product\Price\PriceTableResolver;
use Magento\Catalog\Model\Product;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Indexer\CustomerGroupDimensionProvider;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Indexer\DimensionFactory;
use Magento\Store\Model\Indexer\WebsiteDimensionProvider;
use Magento\Store\Model\StoreManagerInterface;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2b\Model\Customer\Attributes;
use Spartrak\B2b\Model\Group\GroupCode;
use Spartrak\B2b\Model\Group\GroupResolver;
use Spartrak\B2b\Model\Group\ManagedGroups;
use Spartrak\B2bPricing\Model\Price\Audience;
use Spartrak\B2bPricing\Model\Price\AudienceGroups;
use Spartrak\B2bPricing\Model\Price\PricedProductTypes;
use Spartrak\B2bPricing\Model\Price\Projector;

/**
 * Answers "why does this customer see this price?" — read from the same
 * services the storefront uses, link by link, so the first broken link is the
 * cause rather than a guess.
 *
 *   account type + status → the group the account SHOULD be in (GroupResolver)
 *   the group it IS in    → customer_entity.group_id
 *   that group            → the B2B group map the storefront reads (AudienceGroups, cached)
 *   the product           → its list and audience prices, and its type
 *   the figures           → Projector::figuresFor, the storefront's own rule
 *   the price index       → what listings, sorting and the price filter read
 *
 * The one link it cannot see is a shopper's browser session: a session opened
 * before the group changed keeps the old group until the next request that
 * refreshes it (Spartrak_B2bStorefront's SyncCustomerGroup) or a fresh login.
 * The explanation says so when everything server-side is right.
 *
 * READ-ONLY, with one exception the caller has to ask for: $flushGroupMap
 * drops the cached group map first, so a stale cache can be told apart from
 * real data. GroupResolver::resolve() can create a missing BASE group (that
 * is its contract for every save); a missing base group is reported before it
 * is called, so this never happens silently.
 */
class PriceExplanation
{
    public const OK = 'ok';
    public const PROBLEM = 'problem';
    public const INFO = 'info';

    public function __construct(
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly StoreManagerInterface $storeManager,
        private readonly ManagedGroups $managedGroups,
        private readonly GroupResolver $groupResolver,
        private readonly AudienceGroups $audienceGroups,
        private readonly Projector $projector,
        private readonly ResourceConnection $resourceConnection,
        private readonly PriceTableResolver $priceTableResolver,
        private readonly DimensionFactory $dimensionFactory
    ) {
    }

    /**
     * @return array<int, array{label: string, value: string, status: string, hint: string}>
     * @throws LocalizedException when the customer or the product does not exist
     */
    public function explain(int $customerId, string $sku, bool $flushGroupMap = false): array
    {
        if ($flushGroupMap) {
            $this->audienceGroups->flush();
        }

        $customer = $this->customerRepository->getById($customerId);
        $storeId = $this->storeIdFor($customer);
        $websiteId = (int) $this->storeManager->getStore($storeId)->getWebsiteId();

        $lines = [];
        $lines[] = $this->line('Customer', sprintf(
            '#%d %s %s <%s>, store %d',
            $customerId,
            (string) $customer->getFirstname(),
            (string) $customer->getLastname(),
            (string) $customer->getEmail(),
            $storeId
        ));

        $accountType = $this->attribute($customer, Attributes::ACCOUNT_TYPE);
        $status = $this->attribute($customer, Attributes::STATUS);
        $lines[] = AccountType::isB2b($accountType)
            ? $this->line('Account type', (string) $accountType, self::OK)
            : $this->line(
                'Account type',
                $accountType ?? '(none)',
                self::PROBLEM,
                'Not a business account: it buys at retail prices by design.'
            );
        $lines[] = $this->line('Application status', $status ?? '(none)');

        $groupId = (int) $customer->getGroupId();
        $lines[] = $this->line('Customer group', $this->describeGroup($groupId));

        $expected = $this->expectedGroup($accountType, $status, $customerId, $storeId, $lines);
        if ($expected !== null) {
            $lines[] = $expected === $groupId
                ? $this->line('Expected group', $this->describeGroup($expected), self::OK)
                : $this->line(
                    'Expected group',
                    $this->describeGroup($expected),
                    self::PROBLEM,
                    'The account is in the wrong group. Saving the customer in the admin re-derives it.'
                );
        }

        $audience = $this->audienceGroups->forGroup($groupId);
        $code = $this->managedGroups->codeOf($groupId);
        if ($audience !== null) {
            $lines[] = $this->line('B2B pricing map', sprintf(
                '%s prices, %s%% tier discount',
                $audience['audience'],
                $this->number($audience['discount'])
            ), self::OK);
        } elseif ($code !== null && GroupCode::isManaged($code)) {
            $lines[] = $this->line(
                'B2B pricing map',
                'this B2B group is missing from the map',
                self::PROBLEM,
                $flushGroupMap
                    ? 'Missing even when rebuilt: the group is not a base group and no ACTIVE tier owns it.'
                    : 'The cached map is stale. Re-run with --flush-group-map, or run bin/magento cache:clean.'
            );
        } else {
            $lines[] = $this->line('B2B pricing map', 'not a B2B group: retail prices', self::INFO);
        }

        $product = $this->product($sku, $storeId);
        $productLine = sprintf(
            '#%d %s, type %s',
            (int) $product->getId(),
            (string) $product->getData('sku'),
            (string) $product->getTypeId()
        );
        $lines[] = PricedProductTypes::includes($product->getTypeId())
            ? $this->line('Product', $productLine, self::OK)
            : $this->line(
                'Product',
                $productLine,
                self::PROBLEM,
                'Composite products take their price from their children: explain a child SKU instead.'
            );
        $lines[] = $this->line('List price', $this->figure($product->getData('price')));

        foreach (Audience::all() as $type) {
            $lines[] = $this->line(
                ucfirst($type) . ' price',
                $this->figure($product->getData(Audience::priceAttribute($type)))
            );
        }

        $lines[] = $this->line('Retail special', $this->figure($product->getData('special_price')) . sprintf(
            ' (from %s to %s)',
            (string) ($product->getData('special_from_date') ?: '-'),
            (string) ($product->getData('special_to_date') ?: '-')
        ));

        $figures = $this->projector->figuresFor([$product], $groupId)[(int) $product->getId()] ?? null;
        $lines[] = $figures === null
            ? $this->line('This group pays', 'no usable list price', self::PROBLEM)
            : $this->line('This group pays', $this->pays($figures['original'], $figures['final']), self::INFO);

        $lines[] = $this->indexLine((int) $product->getId(), $groupId, $websiteId, $figures);

        $lines[] = $this->line(
            'Shopper session',
            'not visible from here',
            self::INFO,
            'If every line above is right, the shopper\'s session predates the group change: '
            . 'signing out and in again (or any page load after this deploy) refreshes it.'
        );

        return $lines;
    }

    /**
     * @param array<int, array{label: string, value: string, status: string, hint: string}> $lines
     */
    private function expectedGroup(
        ?string $accountType,
        ?string $status,
        int $customerId,
        int $storeId,
        array &$lines
    ): ?int {
        if (AccountType::isB2b($accountType)
            && $this->managedGroups->findByCode(GroupCode::base((string) $accountType)) === null
        ) {
            $lines[] = $this->line(
                'Base group',
                GroupCode::base((string) $accountType) . ' does not exist',
                self::PROBLEM,
                'Run bin/magento setup:upgrade: Spartrak_B2b\'s CreateBaseB2bGroups patch creates it.'
            );

            return null;
        }

        return $this->groupResolver->resolve($accountType, $status, $customerId, $storeId);
    }

    /**
     * @param array{original: float, final: float}|null $figures
     * @return array{label: string, value: string, status: string, hint: string}
     */
    private function indexLine(int $productId, int $groupId, int $websiteId, ?array $figures): array
    {
        $connection = $this->resourceConnection->getConnection();
        $table = $this->priceTableResolver->resolve('catalog_product_index_price', [
            $this->dimensionFactory->create(WebsiteDimensionProvider::DIMENSION_NAME, (string) $websiteId),
            $this->dimensionFactory->create(CustomerGroupDimensionProvider::DIMENSION_NAME, (string) $groupId),
        ]);

        $row = $connection->fetchRow(
            $connection->select()
                ->from($table, ['price', 'final_price'])
                ->where('entity_id = ?', $productId)
                ->where('customer_group_id = ?', $groupId)
                ->where('website_id = ?', $websiteId)
        );

        if (!$row) {
            return $this->line(
                'Price index',
                'no row for this group and website',
                self::PROBLEM,
                'Run bin/magento indexer:reindex catalog_product_price.'
            );
        }

        $value = $this->pays((float) $row['price'], (float) $row['final_price']);
        $matches = $figures !== null
            && abs($figures['original'] - (float) $row['price']) < 0.005
            && abs($figures['final'] - (float) $row['final_price']) < 0.005;

        return $matches
            ? $this->line('Price index', $value, self::OK)
            : $this->line(
                'Price index',
                $value,
                self::PROBLEM,
                'Stale: listings and sorting disagree with the product page. '
                . 'Run bin/magento indexer:reindex catalog_product_price.'
            );
    }

    private function product(string $sku, int $storeId): Product
    {
        try {
            $product = $this->productRepository->get($sku, false, $storeId);
        } catch (NoSuchEntityException) {
            throw new LocalizedException(__('No product has the SKU "%1".', $sku));
        }

        if (!$product instanceof Product) {
            throw new LocalizedException(__('The product "%1" could not be loaded.', $sku));
        }

        return $product;
    }

    private function storeIdFor(CustomerInterface $customer): int
    {
        $storeId = (int) $customer->getStoreId();

        if ($storeId > 0) {
            return $storeId;
        }

        return (int) $this->storeManager->getWebsite((int) $customer->getWebsiteId())->getDefaultStore()->getId();
    }

    private function describeGroup(int $groupId): string
    {
        return sprintf('#%d "%s"', $groupId, $this->managedGroups->codeOf($groupId) ?? '(deleted)');
    }

    private function attribute(CustomerInterface $customer, string $code): ?string
    {
        $value = $customer->getCustomAttribute($code)?->getValue();

        return $value === null || $value === '' || is_array($value) ? null : (string) $value;
    }

    private function pays(float $original, float $final): string
    {
        return $final < $original
            ? sprintf('%s (list price %s shown struck)', $this->number($final), $this->number($original))
            : sprintf('%s (no reduction)', $this->number($final));
    }

    private function figure(mixed $value): string
    {
        return $value === null || $value === '' ? '-' : $this->number((float) $value);
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }

    /**
     * @return array{label: string, value: string, status: string, hint: string}
     */
    private function line(string $label, string $value, string $status = self::INFO, string $hint = ''): array
    {
        return ['label' => $label, 'value' => $value, 'status' => $status, 'hint' => $hint];
    }
}
