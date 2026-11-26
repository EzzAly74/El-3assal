<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\CustomerAddress\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Adds the additional-number line to address templates that were SAVED in
 * the database.
 *
 * etc/config.xml puts `T2: {{var additional_phone}}` into all four address
 * templates — but only as a default. Core lets these templates be saved at
 * default, website and store-view scope (Stores > Configuration > Customers >
 * Customer Configuration > Address Templates), and a saved row outranks
 * config.xml at that scope. Such a row predates the additional number, so the
 * order page, emails and PDFs rendered from it never print it, whatever the
 * default says.
 *
 * Each saved row is EDITED, not replaced: the T2 line is inserted directly
 * after the telephone line, so any other change a merchant made to their
 * template survives. A row that already mentions additional_phone is left
 * alone, which also makes the patch safe to reason about if it were re-run.
 * `oneline` carries no phone numbers in core either and is not touched.
 */
class AddAdditionalPhoneToStoredAddressTemplates implements DataPatchInterface
{
    /**
     * Template code => the line to add, exactly as etc/config.xml writes it.
     */
    private const LINES = [
        'text' => '{{depend additional_phone}}T2: {{var additional_phone}}{{/depend}}',
        'html' => '{{depend additional_phone}}<br />T2: <a href="tel:{{var additional_phone}}">'
            . '{{var additional_phone}}</a>{{/depend}}',
        'pdf' => '{{depend additional_phone}}T2: {{var additional_phone}}|{{/depend}}',
    ];

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup
    ) {
    }

    /**
     * @return string[]
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @return string[]
     */
    public function getAliases(): array
    {
        return [];
    }

    public function apply(): self
    {
        $connection = $this->moduleDataSetup->getConnection();
        $table = $this->moduleDataSetup->getTable('core_config_data');

        foreach (self::LINES as $code => $line) {
            $rows = $connection->fetchPairs(
                $connection->select()
                    ->from($table, ['config_id', 'value'])
                    ->where('path = ?', 'customer/address_templates/' . $code)
            );

            foreach ($rows as $configId => $value) {
                $value = (string) $value;

                if ($value === '' || str_contains($value, 'additional_phone')) {
                    continue;
                }

                $connection->update(
                    $table,
                    ['value' => self::withLine($value, $line)],
                    ['config_id = ?' => (int) $configId]
                );
            }
        }

        return $this;
    }

    /**
     * Insert $line right after the telephone line, or at the end when the
     * template has no telephone line at all.
     *
     * Every value is placed on its own line, as config.xml does; the
     * separators (`<br />`, `|`) live inside the {{depend}} so an address with
     * no additional number renders exactly as before.
     */
    public static function withLine(string $template, string $line): string
    {
        $count = 0;
        // A callback rather than a replacement string, so nothing in $line is
        // ever read as a backreference.
        $result = preg_replace_callback(
            '#\{\{depend telephone\}\}.*?\{\{/depend\}\}#s',
            static fn (array $match): string => $match[0] . "\n" . $line,
            $template,
            1,
            $count
        );

        return $count === 1 && is_string($result) ? $result : rtrim($template) . "\n" . $line;
    }
}
