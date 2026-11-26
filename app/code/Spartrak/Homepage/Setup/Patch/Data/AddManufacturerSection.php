<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Homepage\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Spartrak\Homepage\Model\SectionFactory;
use Spartrak\Homepage\Model\SectionRepository;
use Spartrak\Homepage\Model\SectionType;

/**
 * Adds the "تصفح حسب المصنع" manufacturer strip to the homepage, directly after
 * the brand strip (sort 15) and before the part finder (sort 18) — the order
 * the business's reference screenshot shows.
 *
 * Same contract as AddBrandAndFinderSections: keyed on `code`, an existing row
 * is never touched, so an admin who has already created, retitled, moved or
 * disabled the section keeps their choice. Everything set here — heading,
 * order, enabled state — is editable afterwards in Content > Homepage >
 * Homepage Sections; this is a starting row, not hardcoded content.
 *
 * The strip renders nothing until the `manufacturer` attribute has options,
 * so the row is harmless on a store that has not filled them in yet.
 */
class AddManufacturerSection implements DataPatchInterface
{
    private const CODE = 'home_manufacturers';

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly SectionFactory $sectionFactory,
        private readonly SectionRepository $sectionRepository
    ) {
    }

    public function apply(): self
    {
        $this->moduleDataSetup->startSetup();

        $connection = $this->moduleDataSetup->getConnection();
        $table = $this->moduleDataSetup->getTable('spartrak_homepage_section');

        $exists = (bool) $connection->fetchOne(
            $connection->select()->from($table, ['code'])->where('code = ?', self::CODE)
        );

        if (!$exists) {
            $section = $this->sectionFactory->create();
            $section->addData([
                'code' => self::CODE,
                'type' => SectionType::MANUFACTURER_CAROUSEL,
                'title_ar' => 'تصفح حسب المصنع',
                'title_en' => 'Browse by manufacturer',
                'sort_order' => 16,
                'is_active' => 1,
                'product_limit' => 10,
                'category_id' => null,
                'link_url' => null,
            ]);

            $this->sectionRepository->save($section);
        }

        $this->moduleDataSetup->endSetup();

        return $this;
    }

    /**
     * @return string[]
     */
    public static function getDependencies(): array
    {
        return [AddBrandAndFinderSections::class];
    }

    /**
     * @return string[]
     */
    public function getAliases(): array
    {
        return [];
    }
}
