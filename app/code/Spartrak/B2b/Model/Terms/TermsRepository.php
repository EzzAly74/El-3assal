<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Terms;

use Magento\Framework\App\ResourceConnection;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2b\Model\Locale\BilingualLabel;

/**
 * Each account type's terms and conditions — which are also its policy text
 * (client rules 3 and 4, 2026-12-02).
 *
 * Edited in B2B › Terms and Conditions with a rich-text editor (never CMS —
 * the client's instruction). One row per account type, with the project's
 * bilingual pair of columns; BilingualLabel picks the store view's language.
 *
 * A plain keyed table read through the connection: there is no entity
 * lifecycle here (no create/delete, exactly two rows), so a model, resource
 * and collection would be three classes of ceremony around one SELECT.
 */
class TermsRepository
{
    private const TABLE = 'spartrak_b2b_terms';

    /** @var array<string, array{content_en: string, content_ar: string, updated_at: string}|null> */
    private array $memo = [];

    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly BilingualLabel $bilingualLabel
    ) {
    }

    /**
     * @return array{content_en: string, content_ar: string, updated_at: string}|null
     */
    public function get(string $accountType): ?array
    {
        if (!AccountType::isB2b($accountType)) {
            return null;
        }

        if (array_key_exists($accountType, $this->memo)) {
            return $this->memo[$accountType];
        }

        $connection = $this->resourceConnection->getConnection();
        $row = $connection->fetchRow(
            $connection->select()
                ->from($this->resourceConnection->getTableName(self::TABLE))
                ->where('account_type = ?', $accountType)
        );

        return $this->memo[$accountType] = $row ? [
            'content_en' => (string) $row['content_en'],
            'content_ar' => (string) $row['content_ar'],
            'updated_at' => (string) $row['updated_at'],
        ] : null;
    }

    /**
     * The terms HTML in the current locale's language, falling back to the
     * other language rather than to nothing. '' when none is written.
     *
     * The value is admin-authored editor HTML; the storefront template
     * escapes it against an allow-list of tags before printing.
     */
    public function contentFor(string $accountType): string
    {
        $row = $this->get($accountType);

        if ($row === null) {
            return '';
        }

        return $this->bilingualLabel->choose($row['content_en'], $row['content_ar']);
    }

    public function save(string $accountType, string $contentEn, string $contentAr): void
    {
        if (!AccountType::isB2b($accountType)) {
            return;
        }

        $this->resourceConnection->getConnection()->insertOnDuplicate(
            $this->resourceConnection->getTableName(self::TABLE),
            [
                'account_type' => $accountType,
                'content_en' => $contentEn,
                'content_ar' => $contentAr,
            ],
            ['content_en', 'content_ar']
        );

        unset($this->memo[$accountType]);
    }
}
