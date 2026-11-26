<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\PickupLocation\Model;

use Magento\Checkout\Api\Data\ShippingInformationInterface;
use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Directory\Model\ResourceModel\Region\CollectionFactory as RegionCollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\ScopeInterface;

/**
 * A depot the shopper names at checkout because the store does not list it
 * (Figma 1538:11332 / 1540:12040, "اضف موقف").
 *
 * ===========================================================================
 * NOT A DEPOT RECORD
 * ===========================================================================
 * The business rule: the depot is NOT saved to the depot list. It belongs to
 * this one order. So nothing here touches `spartrak_pickup_depot` — the name,
 * the governorate and the details live on the quote/order shipping address,
 * the same place a listed depot is snapshotted, with:
 *
 *   spartrak_pickup_type    'depot'   — it IS a depot collection
 *   spartrak_pickup_id      NULL      — there is no record to point at
 *   spartrak_pickup_custom  1         — the explicit marker, never inferred
 *                                       from a missing id
 *
 * and the admin reads it as an order note
 * (Observer\NoteCustomDepotOnOrder).
 *
 * A listed depot's snapshot drives every downstream screen — the admin's
 * pickup block, the dispatcher's panel, the customer's order page — so the
 * custom one renders on all of them with no further code.
 *
 * THE DRIVER GATE (ConsignmentPolicy) asks for a depot id and finds none, so a
 * custom depot is never BLOCKED from dispatch: the dispatcher cannot be held
 * up by a network record that cannot exist, and the panel offers the five
 * driver fields with every one of them optional.
 *
 * That is a rule about what is REQUIRED, and it used to be read as a rule
 * about what is TRUE. Every customer-facing screen asked the gate's question,
 * so an order with a driver, a plate and a vehicle photo already recorded
 * against it still showed no driver card and described itself in the branch
 * channel's words. `ConsignmentPolicy::carriesWithDriver()` is the question
 * those screens ask now: a recorded driver is shown, whether or not any
 * network said one was due. See that class's header.
 *
 * ===========================================================================
 * THE GOVERNORATE
 * ===========================================================================
 * Not in the Figma modal; added by decision. Egypt is in
 * general/region/state_required (Setup\Patch\Data\AddEgyptGovernorates), so an
 * order address without a region_id is refused at place-order. The value must
 * be one of the store's own governorates for the store's country.
 */
class CustomDepot
{
    /** Address column carrying the "shopper-added" marker. */
    public const FLAG = 'spartrak_pickup_custom';

    /** Matches the inputs' maxlength in pickup-locations.html. */
    private const NAME_MAX = 100;
    private const DETAILS_MAX = 500;

    /** @var array<int, array{id: int, name: string}>|null */
    private ?array $regions = null;

    public function __construct(
        private readonly RegionCollectionFactory $regionCollectionFactory,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * The custom depot carried by this shipping-information request, as a
     * location array in LocationCatalog's shape, or null when the shopper
     * chose a listed depot.
     *
     * @return array{id: int, name: string, address: string, region: string, region_id: int}|null
     * @throws LocalizedException when a custom depot was sent but is incomplete
     */
    public function fromShippingInformation(ShippingInformationInterface $information): ?array
    {
        $extension = $information->getExtensionAttributes();

        if ($extension === null) {
            return null;
        }

        $name = $this->clean((string) $extension->getSpartrakCustomDepotName());
        $details = $this->clean((string) $extension->getSpartrakCustomDepotDetails());
        $regionId = (int) $extension->getSpartrakCustomDepotRegionId();

        if ($name === '' && $details === '' && $regionId === 0) {
            return null;
        }

        if ($name === '' || $details === '') {
            throw new LocalizedException(__('Please enter the depot name and its details.'));
        }

        if (mb_strlen($name) > self::NAME_MAX || mb_strlen($details) > self::DETAILS_MAX) {
            throw new LocalizedException(
                __('The depot name or details are too long. Please shorten them and try again.')
            );
        }

        $region = $this->findRegion($regionId);

        if ($region === null) {
            throw new LocalizedException(__('Please choose the depot\'s governorate.'));
        }

        return [
            'id' => 0,
            'name' => $name,
            'address' => $details,
            'region' => $region['name'],
            'region_id' => $region['id'],
        ];
    }

    /**
     * Whether an address (quote or order) carries a shopper-added depot.
     */
    public function isCustom(?DataObject $address): bool
    {
        return $address !== null && (int) $address->getData(self::FLAG) === 1;
    }

    /**
     * The store country's governorates, in the store's language, for the
     * modal's select.
     *
     * @return array<int, array{id: int, name: string}>
     */
    public function getRegions(): array
    {
        if ($this->regions !== null) {
            return $this->regions;
        }

        $collection = $this->regionCollectionFactory->create()
            ->addCountryFilter($this->countryId());

        $regions = [];

        foreach ($collection as $region) {
            $regions[] = [
                'id' => (int) $region->getId(),
                // The collection joins the locale's own name (the Arabic rows
                // AddEgyptGovernorates installs) and falls back to the default.
                'name' => (string) ($region->getName() ?: $region->getDefaultName()),
            ];
        }

        return $this->regions = $regions;
    }

    /**
     * @return array{id: int, name: string}|null
     */
    private function findRegion(int $regionId): ?array
    {
        if ($regionId <= 0) {
            return null;
        }

        foreach ($this->getRegions() as $region) {
            if ($region['id'] === $regionId) {
                return $region;
            }
        }

        return null;
    }

    /**
     * Plain text only: tags stripped and whitespace collapsed. Every place
     * this is printed escapes it as well; this keeps the stored value itself
     * free of markup.
     */
    private function clean(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', strip_tags($value)));
    }

    private function countryId(): string
    {
        return (string) $this->scopeConfig->getValue(
            DirectoryHelper::XML_PATH_DEFAULT_COUNTRY,
            ScopeInterface::SCOPE_STORE
        );
    }
}
