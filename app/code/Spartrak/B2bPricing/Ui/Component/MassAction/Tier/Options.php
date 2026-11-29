<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Ui\Component\MassAction\Tier;

use Magento\Framework\UrlInterface;
use Spartrak\B2bPricing\Model\ResourceModel\Tier\CollectionFactory;
use Spartrak\B2bPricing\Model\Tier;
use Spartrak\B2bPricing\Model\Tier\TierLabel;

/**
 * The tiers offered under "Assign to tier" on the assignment grid, built
 * from the tiers that actually exist.
 *
 * WHY A MASS ACTION RATHER THAN A MULTI-SELECT FORM
 * =================================================
 * The brief asks for clients to be assignable to a tier as a multi-select.
 * Magento's own answer to exactly that shape — Customers > All Customers >
 * Assign a Customer Group — is a grid with a sub-menu mass action, and it is
 * a better answer than a bespoke form: the admin gets filtering, search,
 * paging and "select all matching" for free, so picking the fifty
 * distributors in Alexandria is a filter and two clicks rather than scrolling
 * a list box.
 *
 * This class is the same pattern as Magento\Customer\Ui\Component\MassAction\
 * Group\Options, reading tiers instead of customer groups.
 *
 * ACTIVE TIERS ONLY, PLUS ONE WAY OUT
 * ===================================
 * A disabled tier prices nothing, so offering it would be offering to put a
 * customer somewhere that has no effect. "Remove from tier" is always there,
 * because taking somebody out has to be as easy as putting them in — it
 * leaves the account on the standard business price for its audience, not on
 * retail.
 */
class Options implements \JsonSerializable
{
    public const REMOVE_VALUE = 0;

    private const URL_PATH = 'spartrak_b2bpricing/assignment/massAssign';

    private const PARAM_NAME = 'tier_id';

    /** @var array<int, array<string, mixed>>|null */
    private ?array $options = null;

    public function __construct(
        private readonly CollectionFactory $tierCollectionFactory,
        private readonly UrlInterface $urlBuilder,
        private readonly TierLabel $tierLabel
    ) {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    #[\ReturnTypeWillChange]
    public function jsonSerialize()
    {
        if ($this->options !== null) {
            return $this->options;
        }

        $this->options = [];

        $collection = $this->tierCollectionFactory->create();
        $collection->addActiveFilter();

        /** @var Tier $tier */
        foreach ($collection as $tier) {
            $this->options[] = $this->option(
                (int) $tier->getId(),
                $this->tierLabel->for($tier),
                (string) __(
                    'Assign the selected customers to "%1"? Their prices change as soon as you confirm.',
                    $this->tierLabel->for($tier)
                )
            );
        }

        $this->options[] = $this->option(
            self::REMOVE_VALUE,
            (string) __('Remove from tier'),
            (string) __(
                'Take the selected customers out of their tier? They keep their business account '
                . 'and move to the standard price for their account type.'
            )
        );

        return $this->options;
    }

    /**
     * @return array<string, mixed>
     */
    private function option(int $tierId, string $label, string $confirmMessage): array
    {
        return [
            'type' => 'spartrak_tier_' . $tierId,
            'label' => $label,
            'url' => $this->urlBuilder->getUrl(self::URL_PATH, [self::PARAM_NAME => $tierId]),
            'confirm' => [
                'title' => (string) __('Change tier'),
                'message' => $confirmMessage,
            ],
            // Without this the grid tries to render the label as a Knockout
            // template, and a tier called "{{gold}}" would break the menu.
            '__disableTmpl' => true,
        ];
    }
}
