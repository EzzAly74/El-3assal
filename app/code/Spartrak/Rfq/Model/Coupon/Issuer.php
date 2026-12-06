<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model\Coupon;

use Magento\Customer\Model\ResourceModel\Group\CollectionFactory as GroupCollectionFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\SalesRule\Api\CouponRepositoryInterface;
use Magento\SalesRule\Api\Data\ConditionInterface;
use Magento\SalesRule\Api\Data\ConditionInterfaceFactory;
use Magento\SalesRule\Api\Data\CouponInterface;
use Magento\SalesRule\Api\Data\CouponInterfaceFactory;
use Magento\SalesRule\Api\Data\RuleInterface;
use Magento\SalesRule\Api\Data\RuleInterfaceFactory;
use Magento\SalesRule\Api\RuleRepositoryInterface;
use Magento\SalesRule\Model\Coupon;
use Magento\SalesRule\Model\ResourceModel\Coupon as CouponResource;
use Magento\SalesRule\Model\Rule\Condition\Product as ProductCondition;
use Magento\SalesRule\Model\Rule\Condition\Product\Combine as ProductCombine;
use Magento\Store\Model\StoreManagerInterface;
use Spartrak\Rfq\Model\Item;
use Spartrak\Rfq\Model\Request;

/**
 * The negotiation coupon (Figma D4 «كوبون خصم ليك»): a cart price rule with
 * one specific code, made for one quotation.
 *
 *   code           Q1045-EXTRA5 (the request number and the percent)
 *   discount       a percent of the line prices — the quotation's net prices
 *                  once accepted, so 5% × 21,952 = 1,097.60 as D4·a shows
 *   applies to     the quotation's own parts (an action condition on their
 *                  SKUs): a product the customer adds is never discounted,
 *                  as the quotation discount itself is not (C2)
 *   valid until    the expiry the sales team picks («صالح لحد …»)
 *   used           once
 *   for            this customer only — Plugin\SalesRule\CustomerCouponGuard
 *                  («لحسابك بس»); every customer group, so a tier change does
 *                  not break it
 *
 * The rule is a normal cart rule: Marketing › Cart Price Rules shows it, and
 * the cart's coupon box applies and removes it like any other code.
 */
class Issuer
{
    public function __construct(
        private readonly RuleInterfaceFactory $ruleFactory,
        private readonly RuleRepositoryInterface $ruleRepository,
        private readonly ConditionInterfaceFactory $conditionFactory,
        private readonly CouponInterfaceFactory $couponFactory,
        private readonly CouponRepositoryInterface $couponRepository,
        private readonly CouponResource $couponResource,
        private readonly GroupCollectionFactory $groupCollectionFactory,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @param Item[] $items
     * @return array{rule_id: int, code: string}
     * @throws LocalizedException
     */
    public function issue(Request $request, array $items, float $percent, string $expiresOn): array
    {
        if ($percent <= 0 || $percent > 100) {
            throw new LocalizedException(__('The coupon percent must be between 0 and 100.'));
        }

        $skus = $this->skus($items);

        if ($skus === []) {
            throw new LocalizedException(
                __('None of the quoted parts is matched to a catalogue product, so a coupon would discount nothing.')
            );
        }

        $code = $this->uniqueCode($request, $percent);
        $websiteId = (int) $this->storeManager->getStore((int) $request->getData('store_id'))->getWebsiteId();

        /** @var RuleInterface $rule */
        $rule = $this->ruleFactory->create();
        $rule->setName((string) __('Quotation %1 coupon', $request->getIncrementId()))
            ->setDescription((string) __('Issued for quotation %1 (customer %2).', $request->getIncrementId(), $request->getCustomerId()))
            ->setIsActive(true)
            ->setWebsiteIds([$websiteId])
            ->setCustomerGroupIds($this->allGroupIds())
            ->setCouponType(RuleInterface::COUPON_TYPE_SPECIFIC_COUPON)
            ->setUseAutoGeneration(false)
            ->setUsesPerCoupon(1)
            ->setUsesPerCustomer(1)
            ->setToDate($expiresOn)
            ->setSimpleAction(RuleInterface::DISCOUNT_ACTION_BY_PERCENT)
            ->setDiscountAmount($percent)
            ->setDiscountStep(0)
            ->setApplyToShipping(false)
            ->setStopRulesProcessing(false)
            ->setIsRss(false)
            ->setSortOrder(0)
            ->setActionCondition($this->skuCondition($skus));

        $saved = $this->ruleRepository->save($rule);
        $ruleId = (int) $saved->getRuleId();

        /** @var CouponInterface $coupon */
        $coupon = $this->couponFactory->create();
        $coupon->setRuleId($ruleId);
        $coupon->setCode($code);
        $coupon->setType(CouponInterface::TYPE_MANUAL);
        $coupon->setExpirationDate($expiresOn);

        if ($coupon instanceof Coupon) {
            // The rule's own code, as the admin rule screen shows it.
            $coupon->setIsPrimary(true);
        }

        $this->couponRepository->save($coupon);

        return ['rule_id' => $ruleId, 'code' => $code];
    }

    /**
     * @param Item[] $items
     * @return string[]
     */
    private function skus(array $items): array
    {
        $skus = [];

        foreach ($items as $item) {
            $sku = trim((string) $item->getData('sku'));

            if ($item->isAvailable() && $item->getProductId() !== null && $sku !== '') {
                $skus[$sku] = $sku;
            }
        }

        return array_values($skus);
    }

    /**
     * @param string[] $skus
     */
    private function skuCondition(array $skus): ConditionInterface
    {
        /** @var ConditionInterface $sku */
        $sku = $this->conditionFactory->create();
        $sku->setConditionType(ProductCondition::class)
            ->setAttributeName('sku')
            ->setOperator('()')
            ->setValue(implode(', ', $skus));

        /** @var ConditionInterface $combine */
        $combine = $this->conditionFactory->create();
        $combine->setConditionType(ProductCombine::class)
            ->setAggregatorType(ConditionInterface::AGGREGATOR_TYPE_ALL)
            ->setValue('1')
            ->setConditions([$sku]);

        return $combine;
    }

    private function uniqueCode(Request $request, float $percent): string
    {
        $base = str_replace('-', '', $request->getIncrementId()) . '-EXTRA' . rtrim(rtrim(sprintf('%.2F', $percent), '0'), '.');
        $code = $base;

        while ($this->couponResource->exists($code)) {
            $code = $base . '-' . strtoupper(bin2hex(random_bytes(2)));
        }

        return $code;
    }

    /**
     * @return int[]
     */
    private function allGroupIds(): array
    {
        return array_map('intval', $this->groupCollectionFactory->create()->getAllIds());
    }
}
