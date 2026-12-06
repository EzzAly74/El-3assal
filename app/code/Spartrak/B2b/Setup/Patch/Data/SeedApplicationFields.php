<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Spartrak\B2b\Model\Form\RegistrationField;
use Spartrak\B2b\Model\Form\Requirement;

/**
 * Seeds B2B › Application Fields (client, 2026-12-03): one row per
 * registration number. The settings used to live in Stores › Configuration
 * (`spartrak_b2b/form/<field>_<type>[_label_en|…]`); whatever was saved there
 * at the default scope is carried over, then those config rows are removed
 * because nothing reads them any more. A website-scope override, if anyone
 * made one, is not carried over: the new screen, like Application Documents,
 * is global.
 *
 * The authorization number (رقم التفويض) starts as shown and optional for both
 * types, so it is on the form; the admin decides from there.
 *
 * An existing row is never overwritten.
 */
class SeedApplicationFields implements DataPatchInterface
{
    private const CONFIG_PREFIX = 'spartrak_b2b/form/';

    /** code => [label_en, label_ar, placeholder_en, placeholder_ar, company, distributor, sort] */
    private const DEFAULTS = [
        RegistrationField::COMMERCIAL_REGISTER => [
            'Commercial register number', 'رقم السجل التجاري', 'e.g. 123456', 'مثال: 123456',
            Requirement::REQUIRED, Requirement::REQUIRED, 10,
        ],
        RegistrationField::TAX_CARD => [
            'Tax card number', 'رقم البطاقة الضريبية', '9 digits, e.g. 123456789', '9 أرقام، مثال: 123456789',
            Requirement::REQUIRED, Requirement::REQUIRED, 20,
        ],
        RegistrationField::AUTHORIZATION_NUMBER => [
            'Authorization number', 'رقم التفويض', 'Enter the authorization number', 'اكتب رقم التفويض',
            Requirement::OPTIONAL, Requirement::OPTIONAL, 30,
        ],
    ];

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @inheritDoc
     */
    public function getAliases(): array
    {
        return [];
    }

    /**
     * @inheritDoc
     */
    public function apply(): self
    {
        $connection = $this->moduleDataSetup->getConnection();
        $connection->startSetup();

        $configTable = $this->moduleDataSetup->getTable('core_config_data');
        $saved = $connection->fetchPairs(
            $connection->select()
                ->from($configTable, ['path', 'value'])
                ->where('scope = ?', 'default')
                ->where('path LIKE ?', self::CONFIG_PREFIX . '%')
        );

        $value = static function (string $key, string $fallback) use ($saved): string {
            $stored = trim((string) ($saved[self::CONFIG_PREFIX . $key] ?? ''));

            return $stored !== '' ? $stored : $fallback;
        };

        $table = $this->moduleDataSetup->getTable('spartrak_b2b_application_field');

        foreach (self::DEFAULTS as $code => [$labelEn, $labelAr, $placeholderEn, $placeholderAr, $company, $distributor, $sort]) {
            $connection->insertOnDuplicate(
                $table,
                [
                    'code' => $code,
                    'label_en' => $value($code . '_company_label_en', $labelEn),
                    'label_ar' => $value($code . '_company_label_ar', $labelAr),
                    'placeholder_en' => $value($code . '_company_placeholder_en', $placeholderEn),
                    'placeholder_ar' => $value($code . '_company_placeholder_ar', $placeholderAr),
                    'company_requirement' => Requirement::from($value($code . '_company', $company)),
                    'distributor_requirement' => Requirement::from($value($code . '_distributor', $distributor)),
                    'sort_order' => $sort,
                ],
                // Nothing to update: an existing row is the client's.
                ['code']
            );
        }

        $connection->delete($configTable, ['path LIKE ?' => self::CONFIG_PREFIX . '%']);

        $connection->endSetup();

        return $this;
    }
}
