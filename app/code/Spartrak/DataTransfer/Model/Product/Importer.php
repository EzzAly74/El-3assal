<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\Model\Product;

use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Lock\LockManagerInterface;
use Psr\Log\LoggerInterface;
use Magento\Framework\Math\Random;
use Magento\ImportExport\Model\History;
use Magento\ImportExport\Model\HistoryFactory;
use Magento\ImportExport\Model\Import;
use Magento\ImportExport\Model\Import\Adapter as ImportAdapter;
use Magento\ImportExport\Model\Import\ErrorProcessing\ProcessingErrorAggregatorInterface;
use Magento\ImportExport\Model\ImportFactory;
use Magento\Store\Model\StoreManagerInterface;
use Spartrak\DataTransfer\Model\Import\ImportedProductReindexer;
use Spartrak\DataTransfer\Model\Photo\PhotoMerger;
use Spartrak\DataTransfer\Model\Photo\ProductPhotoWriter;
use Spartrak\DataTransfer\Model\Photo\PhotoRows;
use Spartrak\DataTransfer\Model\Photo\UploadBatch;
use Spartrak\DataTransfer\Model\Text\ArabicNumerals;
use Spartrak\DataTransfer\Model\Xlsx\Reader;

/**
 * Brings an edited product sheet back in — THROUGH MAGENTO'S OWN IMPORT.
 *
 * This class does not write a single product. It turns the .xlsx into the CSV
 * Magento's product import reads, then runs that import exactly as System >
 * Data Transfer > Import does: the same validation, the same error messages,
 * the same entry in System > Import History — and afterwards the imported
 * products are reindexed (Model\Import\ImportedProductReindexer).
 * Everything the native import guarantees is guaranteed here, and nothing it
 * refuses can slip through.
 *
 * ===========================================================================
 * ALL OR NOTHING
 * ===========================================================================
 * The validation strategy is "stop on error" with zero errors allowed: one bad
 * row and NOTHING is imported, and every problem is reported with its sheet
 * row. A bulk edit that half-applies is worse than one that does not apply —
 * the admin cannot tell which half went in.
 *
 * ===========================================================================
 * ADD / UPDATE BY SKU, EMPTY MEANS "LEAVE IT"
 * ===========================================================================
 * Behaviour is Magento's "Add/Update". An empty cell leaves the stored value
 * alone; to clear a value on purpose, type __EMPTY__VALUE__ (Magento's own
 * marker). A row whose SKU is new CREATES a product, exactly as the native
 * import does — which needs attribute_set_code and product_type, both of
 * which the default-scope sheet carries. Status is the exception Magento
 * forces: see StatusCell for how it is kept from turning into "disabled".
 *
 * ===========================================================================
 * ONLY WHAT CHANGED GOES IN
 * ===========================================================================
 * Every row is compared with the product as it is stored now (ProductValues +
 * RowComparator) and an untouched row is not sent to Magento at all. Exporting
 * the whole catalogue to change a few prices then validates, writes and
 * reindexes a few products, not thousands — the import's cost follows the
 * edit, not the size of the sheet.
 *
 * ===========================================================================
 * NEW PRODUCTS GET A URL KEY AND A WEBSITE, EXISTING ONES KEEP THEIRS
 * ===========================================================================
 * The sheet has no url_key column, so Magento would build a new product's key
 * from its Arabic name — and refuse the sheet as soon as two names
 * transliterate alike (NewProductUrlKey). It has no product_websites column
 * either, and Magento creates a product without one on NO website: enabled,
 * in stock, and invisible on the storefront. Every default-scope row of a
 * product that is on no website — a new SKU, or one an earlier upload created
 * that way — is therefore given the default website, the one the admin
 * product form preselects, and is imported even if nothing else in it
 * changed: uploading the sheet again repairs such a catalogue. Any other row
 * leaves product_websites empty, which Magento reads as "keep its websites".
 *
 * Rows of new SKUs are sent as their own import WITH a url_key column.
 * Existing SKUs go in a second import WITHOUT one, because an empty url_key
 * cell is not "leave it": Magento reads it as "rebuild the key from the
 * name", which would rewrite every edited product's URL. Both are validated
 * before either is imported, so the upload stays all or nothing.
 *
 * ===========================================================================
 * ONE UPLOAD: A SHEET, PHOTOS, OR BOTH
 * ===========================================================================
 * The admin page uploads the sheet and each photo into an UploadBatch, then
 * asks for a preview() — every check, Magento's validation included, with
 * nothing written — and finally import(). Photos are matched to products by
 * name and folded into the image columns by Photo\PhotoMerger / PhotoRows.
 *
 * ===========================================================================
 * PHOTOS AND CATEGORIES DO NOT GO THROUGH MAGENTO'S IMPORT
 * ===========================================================================
 * Both are written by this module (Photo\ProductPhotoWriter, CategoryLinks),
 * in bulk. A row that changes nothing else never enters Magento's import at
 * all — no attribute validation, URL rewrites or price reindex for a photo:
 * 8 908 image-only rows are seconds, not many minutes. Photos are stored
 * once (Photo\PhotoStore) however many products show them, and are in no
 * index, so only those products' pages are refreshed; category changes are
 * reindexed. A row that also changes product data goes through Magento's
 * import as before, and its photos and categories are written right after
 * it, before its reindex.
 *
 * ===========================================================================
 * CATEGORIES
 * ===========================================================================
 * The category IDs cell is the product's complete list and is checked against
 * the store's categories while the sheet is read, so an unknown id stops the
 * upload before anything is written. It never reaches Magento's import, whose
 * name-path column could not carry it safely; CategoryLinks writes it right
 * after the import, before the reindex (see CategoryLinks).
 *
 * ===========================================================================
 * ARABIC
 * ===========================================================================
 * Text is UTF-8 end to end (xlsx in, CSV out, both UTF-8 — the import reads
 * UTF-8). Numbers and dates typed with Arabic-Indic digits are normalised
 * (Text\ArabicNumerals); a date Excel stored as a serial number is converted.
 * Headers are matched by their bracketed code, so an Arabic sheet and an
 * English sheet import identically.
 */
class Importer
{
    public const EMPTY_VALUE = Import::DEFAULT_EMPTY_ATTRIBUTE_VALUE_CONSTANT;

    /** Excel's day 0 for the 1900 date system, as a Unix day number. */
    private const EXCEL_EPOCH_OFFSET = 25569;

    /** Products compared per collection load. */
    private const BATCH = 500;

    /** Magento's import name for the status attribute. */
    private const STATUS_COLUMN = 'product_online';

    private const URL_KEY_COLUMN = 'url_key';

    private const LOCK = 'spartrak_datatransfer_product_import';

    /**
     * Columns this module writes itself (CategoryLinks, ProductPhotoWriter),
     * never through Magento's import: a row that changes only these never
     * goes through Magento's import at all.
     */
    private const OWN_COLUMNS = [
        ...PhotoRows::ROLES, PhotoRows::MORE, PhotoRows::ALT, ColumnSet::CATEGORY_IDS, ColumnSet::CATEGORY_NAMES,
    ];

    private const WEBSITES_COLUMN = 'product_websites';

    /**
     * @param RowValidatorInterface[] $rowValidators business rules owned by other
     *        modules (DI argument), see RowValidatorInterface
     */
    public function __construct(
        private readonly Reader $reader,
        private readonly ColumnSet $columnSet,
        private readonly ArabicNumerals $numerals,
        private readonly StatusCell $statusCell,
        private readonly ProductValues $productValues,
        private readonly RowComparator $comparator,
        private readonly NewProductUrlKey $newProductUrlKey,
        private readonly CategoryLinks $categoryLinks,
        private readonly GalleryLinks $galleryLinks,
        private readonly UploadBatch $batch,
        private readonly PhotoMerger $photoMerger,
        private readonly ProductPhotoWriter $photoWriter,
        private readonly ImportedProductReindexer $reindexer,
        private readonly LockManagerInterface $lockManager,
        private readonly LoggerInterface $logger,
        private readonly ProductResource $productResource,
        private readonly StoreManagerInterface $storeManager,
        private readonly ImportFactory $importFactory,
        private readonly HistoryFactory $historyFactory,
        private readonly Filesystem $filesystem,
        private readonly Random $random,
        private readonly array $rowValidators = []
    ) {
    }

    /**
     * Checks an upload batch exactly as import() would — every rule, and
     * Magento's own validation — and writes nothing. What the admin sees
     * before choosing to apply.
     *
     * @return array{valid: bool, rows: int, unchanged: int, changes: array<int, array{where: string, sku: string, isNew: bool, fields: array<int, array{label: string, old: string, new: string}>}>, errors: string[]}
     * @throws LocalizedException when the batch holds nothing usable
     */
    public function preview(string $batchId): array
    {
        $plan = $this->plan($batchId);
        $summary = ['rows' => $plan['read'], 'unchanged' => $plan['read'] - $plan['sheetRowsKept']];

        if ($plan['errors'] !== []) {
            return ['valid' => false, 'changes' => [], 'errors' => $this->sorted($plan['errors'])] + $summary;
        }

        $outcome = $plan['rows'] === []
            ? ['errors' => []]
            : $this->withCsvFiles($plan, fn (WriteInterface $var, array $csvFiles, array $ownRows): array => $this->runImports($var, $csvFiles, $ownRows, $plan['remove'], '', $batchId, false));

        return [
            'valid' => $outcome['errors'] === [],
            'changes' => $this->describeChanges($plan),
            'errors' => $outcome['errors'],
        ] + $summary;
    }

    /**
     * Applies an upload batch: the sheet's changes, the photos, categories and
     * removed images — all of it or, if anything fails validation, none of it.
     *
     * @return array{imported: bool, rows: int, unchanged: int, created: int, updated: int, errors: array<int, string>}
     * @throws LocalizedException when the batch holds nothing usable
     */
    public function import(string $batchId): array
    {
        // One import at a time, store-wide: two admins applying sheets that
        // touch the same products would otherwise interleave their writes.
        if (!$this->lockManager->lock(self::LOCK, 0)) {
            throw new LocalizedException(__('Another product import is running right now. Wait for it to finish, then press Apply again.'));
        }

        try {
            return $this->importLocked($batchId);
        } finally {
            $this->lockManager->unlock(self::LOCK);
        }
    }

    /**
     * @return array{imported: bool, rows: int, unchanged: int, created: int, updated: int, errors: array<int, string>}
     * @throws LocalizedException
     */
    private function importLocked(string $batchId): array
    {
        $plan = $this->plan($batchId);
        $summary = ['rows' => $plan['read'], 'unchanged' => $plan['read'] - $plan['sheetRowsKept']];

        if ($plan['errors'] !== []) {
            return ['imported' => false, 'created' => 0, 'updated' => 0, 'errors' => $this->sorted($plan['errors'])] + $summary;
        }

        if ($plan['rows'] === []) {
            return ['imported' => true, 'created' => 0, 'updated' => 0, 'errors' => []] + $summary;
        }

        $sheet = $this->batch->sheet($batchId);

        return $this->withCsvFiles(
            $plan,
            fn (WriteInterface $var, array $csvFiles, array $ownRows): array => $this->runImports(
                $var,
                $csvFiles,
                $ownRows,
                $plan['remove'],
                $sheet['name'] ?? 'photos',
                $batchId,
                true
            )
        ) + $summary;
    }

    /**
     * Everything up to Magento's validation: the sheet read and normalised,
     * the photos merged in, and only the rows that change something kept.
     *
     * @return array{header: array<int, string>, rows: array<int, array{0: int, 1: array<string, string>}>, changes: array<int, array<string, array{0: string, 1: string}>>, ids: array<string, int>, noWebsite: array<int, true>, remove: array<string, string[]>, read: int, sheetRowsKept: int, errors: string[]}
     * @throws LocalizedException
     */
    private function plan(string $batchId): array
    {
        $sheet = $this->batch->sheet($batchId);
        $photos = $this->batch->photos($batchId);

        if ($sheet === null && $photos === []) {
            throw new LocalizedException(__('Add an Excel sheet, product photos, or both.'));
        }

        [$header, $rows, $errors] = $sheet !== null ? $this->readSheet($sheet['path']) : [['sku'], [], []];
        $plan = ['header' => $header, 'rows' => [], 'changes' => [], 'viaMagento' => [], 'ids' => [], 'noWebsite' => [], 'remove' => [],
            'read' => count($rows), 'sheetRowsKept' => 0, 'errors' => $errors];

        if ($errors !== []) {
            return $plan;
        }

        $merged = $this->photoMerger->merge($header, $rows, $photos === [] ? [] : $this->batch->photoFiles($batchId));

        if ($merged['errors'] !== []) {
            return ['errors' => $merged['errors']] + $plan;
        }

        $rows = $merged['rows'];
        $ids = $this->productIds(array_map(static fn (array $row): string => $row[1]['sku'], $rows));
        $noWebsite = $this->withoutWebsite($ids);
        $remove = [];

        foreach ($merged['remove'] as $sku => $paths) {
            $remove[mb_strtolower((string) $sku)] = $paths;
        }

        [$rows, $changes] = $this->changedRows($merged['header'], $rows, $ids, $noWebsite, $remove);
        $ruleErrors = [];

        foreach ($this->rowValidators as $validator) {
            if ($validator instanceof RowValidatorInterface) {
                $ruleErrors[] = $validator->validate($rows, $changes, $ids);
            }
        }

        $ruleErrors = array_merge([], ...$ruleErrors);

        if ($ruleErrors !== []) {
            return ['errors' => $ruleErrors] + $plan;
        }

        $viaMagento = [];

        foreach ($rows as $index => [, $values]) {
            $id = $ids[mb_strtolower($values['sku'])] ?? null;
            $viaMagento[$index] = $id === null
                || (($values['store_view_code'] ?? '') === '' && isset($noWebsite[$id]))
                || array_diff(array_keys($changes[$index]), self::OWN_COLUMNS) !== [];
        }

        return [
            'header' => $merged['header'],
            'rows' => $rows,
            'changes' => $changes,
            'viaMagento' => $viaMagento,
            'ids' => $ids,
            'noWebsite' => $noWebsite,
            'remove' => $remove,
            'sheetRowsKept' => count(array_filter($rows, static fn (array $row): bool => $row[0] > 0)),
        ] + $plan;
    }

    /**
     * Writes the CSV files for the rows that need Magento's import, runs $run
     * on them (and on the rows that do not) and deletes the files again,
     * whatever happens.
     *
     * @param array{header: array<int, string>, rows: array<int, array{0: int, 1: array<string, string>}>, viaMagento: array<int, bool>, ids: array<string, int>, noWebsite: array<int, true>} $plan
     * @param callable(WriteInterface, array<string, array{where: array<int, string>, rows: array<int, array{0: int, 1: array<string, string>}>}>, array<int, array{0: int, 1: array<string, string>}>): array $run
     *        gets the CSV files and the rows written without Magento's import
     * @return array<string, mixed>
     */
    private function withCsvFiles(array $plan, callable $run): array
    {
        $var = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_IMPORT_EXPORT);
        $csvFiles = [];
        $magentoRows = array_values(array_filter($plan['rows'], static fn (int $i): bool => $plan['viaMagento'][$i], ARRAY_FILTER_USE_KEY));
        $ownRows = array_values(array_filter($plan['rows'], static fn (int $i): bool => !$plan['viaMagento'][$i], ARRAY_FILTER_USE_KEY));

        try {
            foreach ($this->parts($plan['header'], $magentoRows, $plan['ids'], $plan['noWebsite']) as [$partHeader, $partRows]) {
                $csvRelative = Import::IMPORT_DIR . 'spartrak_excel_' . $this->random->getRandomString(16) . '.csv';
                $csvFiles[$csvRelative] = [
                    'where' => array_map(
                        fn (array $row): string => rtrim($this->photoMerger->where($row[0], $row[1]['sku']), ': '),
                        $partRows
                    ),
                    'rows' => $partRows,
                ];
                $this->writeCsv($var, $csvRelative, $partHeader, $partRows);
            }

            return $run($var, $csvFiles, $ownRows);
        } finally {
            foreach (array_keys($csvFiles) as $csvRelative) {
                if ($var->isExist($csvRelative)) {
                    $var->delete($csvRelative);
                }
            }
        }
    }

    /**
     * The preview's list: per kept row, each changed field as old → new, and
     * the images it removes.
     *
     * @param array{rows: array<int, array{0: int, 1: array<string, string>}>, changes: array<int, array<string, array{0: string, 1: string}>>, ids: array<string, int>, remove: array<string, string[]>, header: array<int, string>} $plan
     * @return array<int, array{where: string, sku: string, isNew: bool, fields: array<int, array{label: string, old: string, new: string}>}>
     */
    private function describeChanges(array $plan): array
    {
        $columns = $this->columnSet->forImport();
        $out = [];

        foreach ($plan['rows'] as $index => [$rowNumber, $values]) {
            $sku = $values['sku'];
            $fields = [];

            foreach ($plan['changes'][$index] ?? [] as $code => [$old, $new]) {
                $fields[] = ['label' => $columns[$code]['label'] ?? $code, 'old' => $old, 'new' => $new];
            }

            if (($plan['remove'][mb_strtolower($sku)] ?? []) !== []) {
                $fields[] = [
                    'label' => (string) __('Images removed'),
                    'old' => implode(',', $plan['remove'][mb_strtolower($sku)]),
                    'new' => '',
                ];
            }

            $out[] = [
                'where' => rtrim($this->photoMerger->where($rowNumber, $sku), ': '),
                'sku' => $sku,
                'isNew' => !isset($plan['ids'][mb_strtolower($sku)]),
                'fields' => $fields,
            ];
        }

        return $out;
    }

    /**
     * The rows split into one import per kind: existing SKUs with a
     * product_websites column added, new SKUs with url_key as well (see the
     * class comment for why the two cannot share a file). A kind with no rows
     * is left out. Only a default-scope row assigns a website: a store row has
     * no say over websites.
     *
     * @param array<int, string> $header
     * @param array<int, array{0: int, 1: array<string, string>}> $rows
     * @param array<string, int> $ids lower-cased SKU => product id, existing products only
     * @param array<int, true> $noWebsite ids of existing products on no website
     * @return array<int, array{0: array<int, string>, 1: array<int, array{0: int, 1: array<string, string>}>}>
     */
    private function parts(array $header, array $rows, array $ids, array $noWebsite): array
    {
        $existing = [];
        $new = [];

        foreach ($rows as [$rowNumber, $values]) {
            $id = $ids[mb_strtolower($values['sku'])] ?? null;
            $defaultScope = ($values['store_view_code'] ?? '') === '';

            if ($id !== null) {
                $values[self::WEBSITES_COLUMN] = $defaultScope && isset($noWebsite[$id]) ? $this->defaultWebsiteCode() : '';
                $existing[] = [$rowNumber, $values];

                continue;
            }

            $values[self::URL_KEY_COLUMN] = $this->newProductUrlKey->forRow($values);
            $values[self::WEBSITES_COLUMN] = $defaultScope ? $this->defaultWebsiteCode() : '';
            $new[] = [$rowNumber, $values];
        }

        $parts = [];
        // Categories and photos are written by this module, not by Magento's import.
        $csvHeader = array_values(array_diff($header, self::OWN_COLUMNS));

        if ($existing !== []) {
            $parts[] = [[...$csvHeader, self::WEBSITES_COLUMN], $existing];
        }

        if ($new !== []) {
            $parts[] = [[...$csvHeader, self::WEBSITES_COLUMN, self::URL_KEY_COLUMN], $new];
        }

        return $parts;
    }

    /**
     * @param array<int, array{0: int, 1: array<string, string>}> $rows
     * @return array<string, int[]> SKU => the product's complete category id list, for rows that set one
     */
    private function categoryCells(array $rows): array
    {
        $categories = [];

        foreach ($rows as [, $values]) {
            $cell = $values[ColumnSet::CATEGORY_IDS] ?? '';

            if ($cell === '') {
                continue;
            }

            $categories[$values['sku']] = $cell === self::EMPTY_VALUE
                ? []
                : array_map('intval', explode(',', $cell));
        }

        return $categories;
    }

    /**
     * @param array<string, int> $ids lower-cased SKU => product id
     * @return array<int, true> the ids among them assigned to no website
     */
    private function withoutWebsite(array $ids): array
    {
        $without = [];

        foreach (array_chunk(array_values($ids), 1000) as $chunk) {
            $websites = $this->productResource->getWebsiteIdsByProductIds($chunk);

            foreach ($chunk as $id) {
                if (empty($websites[$id])) {
                    $without[$id] = true;
                }
            }
        }

        return $without;
    }

    /**
     * The website of the default store view — not getWebsite() with no
     * argument, which in the admin is the "admin" website no shopper sees.
     */
    private function defaultWebsiteCode(): string
    {
        $store = $this->storeManager->getDefaultStoreView();

        if ($store === null) {
            throw new LocalizedException(__('The store has no default store view to put new products on.'));
        }

        return (string) $this->storeManager->getWebsite($store->getWebsiteId())->getCode();
    }

    /**
     * The sheet, header resolved and every cell normalised.
     *
     * @return array{0: array<int, string>, 1: array<int, array{0: int, 1: array<string, string>}>, 2: array<int, string>}
     *         [column index => import code, list of [sheet row number, code => value], errors]
     * @throws LocalizedException
     */
    private function readSheet(string $xlsxPath): array
    {
        $columns = $this->columnSet->forImport();
        $labels = $this->columnSet->labelIndex();
        $header = null;
        $rows = [];
        $errors = [];

        foreach ($this->reader->read($xlsxPath) as $rowNumber => $cells) {
            if ($this->isEmpty($cells)) {
                continue;
            }

            if ($header === null) {
                $header = $this->resolveHeader($cells, $columns, $labels, $errors);

                if ($errors !== []) {
                    return [$header, [], $errors];
                }

                continue;
            }

            $out = [];

            foreach ($header as $index => $code) {
                $value = trim((string) ($cells[$index] ?? ''));
                $out[$code] = $this->normalise($columns[$code], $value, $rowNumber, $errors);
            }

            // An empty status on a default-scope row would be saved as
            // DISABLED by the import; keep the product's own status instead.
            if (($out[self::STATUS_COLUMN] ?? null) === '' && ($out['store_view_code'] ?? '') === '') {
                $out[self::STATUS_COLUMN] = (string) $this->statusCell->forEmptyCell($out['sku']);
            }

            $rows[] = [(int) $rowNumber, $out];
        }

        if ($header === null || $rows === []) {
            throw new LocalizedException(__('The sheet has no product rows to import.'));
        }

        // The same product twice in one scope: which row was meant is not ours to guess.
        $seen = [];

        foreach ($rows as [$rowNumber, $values]) {
            $key = mb_strtolower($values['sku']) . '|' . ($values['store_view_code'] ?? '');

            if (isset($seen[$key])) {
                $errors[] = (string) __('Row %1: SKU "%2" is already in row %3. Keep one of the two rows.', $rowNumber, $values['sku'], $seen[$key]);
            }

            $seen[$key] ??= $rowNumber;
        }

        return [$header, $rows, $errors];
    }

    /**
     * Only the rows that change something (RowComparator), compared against
     * the stored values in the row's own scope. A new SKU, or a store view the
     * catalogue does not have, is always kept — the import creates the one and
     * reports the other. So is the default-scope row of a product on no
     * website, which the import puts on one, and of a product losing images.
     *
     * An existing product's image cells that did not change are blanked, so
     * Magento's import never re-reads an image file it does not need to.
     *
     * @param array<int, string> $header
     * @param array<int, array{0: int, 1: array<string, string>}> $rows
     * @param array<string, int> $ids lower-cased SKU => product id, existing products only
     * @param array<int, true> $noWebsite ids of existing products on no website
     * @param array<string, string[]> $remove lower-cased SKU => images it loses
     * @return array{0: array<int, array{0: int, 1: array<string, string>}>, 1: array<int, array<string, array{0: string, 1: string}>>}
     *         the kept rows, and each one's changes (RowComparator::changes()), index for index
     */
    private function changedRows(array $header, array $rows, array $ids, array $noWebsite, array $remove): array
    {
        $columns = array_intersect_key($this->columnSet->forImport(), array_flip($header));
        $changes = [];
        $byScope = [];

        foreach ($rows as $index => [, $values]) {
            $id = $ids[mb_strtolower($values['sku'])] ?? null;

            if ($id === null) {
                $changes[$index] = $this->comparator->changes($values, [], $columns);

                continue;
            }

            $byScope[$values['store_view_code'] ?? ''][$id][] = $index;
        }

        foreach ($byScope as $storeCode => $rowsById) {
            $storeId = $this->storeId((string) $storeCode);

            foreach (array_chunk(array_keys($rowsById), self::BATCH, true) as $batch) {
                // A store view the catalogue does not have: kept, the import reports it.
                $current = $storeId === false ? [] : $this->productValues->forProducts($batch, array_values($columns), $storeId);

                foreach ($batch as $id) {
                    foreach ($rowsById[$id] as $index) {
                        $values = $rows[$index][1];
                        $rowChanges = $this->comparator->changes($values, $current[$id] ?? [], $columns);
                        $forced = $storeCode === ''
                            && (isset($noWebsite[$id]) || isset($remove[mb_strtolower($values['sku'])]));

                        if ($rowChanges === [] && !$forced && $storeId !== false) {
                            unset($rows[$index]);

                            continue;
                        }

                        $rows[$index][1] = $this->withoutUnchangedImages($values, $rowChanges);
                        $changes[$index] = $rowChanges;
                    }
                }
            }
        }

        ksort($rows);
        $keptChanges = [];

        foreach (array_keys($rows) as $index) {
            $keptChanges[] = $changes[$index] ?? [];
        }

        return [array_values($rows), $keptChanges];
    }

    /**
     * @param array<string, string> $values
     * @param array<string, array{0: string, 1: string}> $changes
     * @return array<string, string>
     */
    private function withoutUnchangedImages(array $values, array $changes): array
    {
        foreach ([...PhotoRows::ROLES, PhotoRows::MORE, PhotoRows::ALT] as $code) {
            // Magento applies alt text through the image it belongs to.
            $carriesAlt = $code === PhotoRows::MAIN && isset($changes[PhotoRows::ALT]);

            if (isset($values[$code]) && !isset($changes[$code]) && !$carriesAlt) {
                $values[$code] = '';
            }
        }

        return $values;
    }

    /**
     * @param string[] $skus
     * @return array<string, int> lower-cased SKU => product id, existing products only
     */
    private function productIds(array $skus): array
    {
        $ids = [];

        foreach (array_chunk(array_values(array_unique($skus)), 1000) as $chunk) {
            foreach ($this->productResource->getProductsIdsBySkus($chunk) as $sku => $id) {
                $ids[mb_strtolower((string) $sku)] = (int) $id;
            }
        }

        return $ids;
    }

    /**
     * @return int|null|false null for the default scope, false for a store code that does not exist
     */
    private function storeId(string $storeCode): int|null|false
    {
        if ($storeCode === '') {
            return null;
        }

        try {
            return (int) $this->storeManager->getStore($storeCode)->getId();
        } catch (NoSuchEntityException) {
            return false;
        }
    }

    /**
     * @param array<int, string> $header
     * @param array<int, array{0: int, 1: array<string, string>}> $rows
     */
    private function writeCsv(WriteInterface $var, string $csvRelative, array $header, array $rows): void
    {
        $stream = $var->openFile($csvRelative, 'w');

        try {
            $stream->writeCsv(array_values($header));

            foreach ($rows as [, $values]) {
                $stream->writeCsv(array_map(static fn (string $code): string => $values[$code] ?? '', array_values($header)));
            }
        } finally {
            $stream->close();
        }
    }

    /**
     * Header cell => import code. In order of preference: the bracketed code
     * this module writes ("اسم المنتج [name]"), the bare code, then any label
     * the column carries in either language.
     *
     * @param array<int, string> $cells
     * @param array<string, array<string, mixed>> $columns
     * @param array<string, string> $labels
     * @param array<int, string> $errors
     * @return array<int, string> column index => import code
     */
    private function resolveHeader(array $cells, array $columns, array $labels, array &$errors): array
    {
        $header = [];

        foreach ($cells as $index => $cell) {
            $cell = trim($cell);

            if ($cell === '') {
                continue;
            }

            $code = null;

            if (preg_match('/\[([a-z0-9_]+)\]\s*$/u', $cell, $match) === 1 && isset($columns[$match[1]])) {
                $code = $match[1];
            } elseif (isset($columns[$cell])) {
                $code = $cell;
            } else {
                $code = $labels[ColumnSet::normaliseLabel($cell)] ?? null;
            }

            if ($code === null) {
                $errors[] = (string) __('Column "%1" is not one this sheet can import.', $cell);

                continue;
            }

            if (in_array($code, $header, true)) {
                $errors[] = (string) __('Column "%1" appears more than once.', $cell);

                continue;
            }

            $header[$index] = $code;
        }

        if (!in_array('sku', $header, true)) {
            $errors[] = (string) __('The sheet must have a SKU column.');
        }

        return $header;
    }

    /**
     * @param array{code: string, attribute: ?string, kind: string, label: string} $column
     * @param array<int, string> $errors
     */
    private function normalise(array $column, string $value, int $rowNumber, array &$errors): string
    {
        if ($value === '') {
            return $value;
        }

        // Checked before the clear marker: a status cannot be cleared.
        if ($column['kind'] === 'status') {
            $status = $this->statusCell->parse($this->numerals->toLatinDigits($value));

            if ($status === null) {
                $errors[] = (string) __(
                    'Row %1, "%2": "%3" is not a status. Use 1 (enabled) or 2 (disabled).',
                    $rowNumber,
                    $column['label'],
                    $value
                );

                return $value;
            }

            return (string) $status;
        }

        // Exported to be read; whatever the admin typed into it is ignored.
        if ($column['kind'] === 'info') {
            return '';
        }

        if ($value === self::EMPTY_VALUE && $column['kind'] === 'image') {
            $errors[] = (string) __(
                'Row %1, "%2": a product image cannot be cleared from the sheet. Name another photo, or remove it on the product page.',
                $rowNumber,
                $column['label']
            );

            return '';
        }

        if ($value === self::EMPTY_VALUE) {
            return $value;
        }

        if ($column['kind'] === 'image' || $column['kind'] === 'images') {
            $files = array_values(array_filter(
                array_map('trim', preg_split('/[,،;\n]+/u', $value) ?: []),
                static fn (string $file): bool => $file !== ''
            ));

            if ($column['kind'] === 'image' && count($files) > 1) {
                $errors[] = (string) __('Row %1, "%2": name one photo only.', $rowNumber, $column['label']);
            }

            return implode(',', $files);
        }

        if ($column['kind'] === 'categories') {
            return $this->categoryIds($column, $value, $rowNumber, $errors);
        }

        if ($column['kind'] === 'number') {
            $number = $this->numerals->toNumber($value);

            if (!is_numeric($number)) {
                $errors[] = (string) __('Row %1, "%2": "%3" is not a number.', $rowNumber, $column['label'], $value);
            }

            return $number;
        }

        if ($column['kind'] === 'date') {
            $date = $this->numerals->toLatinDigits($value);

            // Excel stores a date the admin typed as a serial day number.
            if (is_numeric($date)) {
                return gmdate('Y-m-d', (int) round(((float) $date - self::EXCEL_EPOCH_OFFSET) * 86400));
            }

            return $date;
        }

        if ($column['kind'] === 'multiselect') {
            return $this->multiselectCell($value);
        }

        return $value;
    }

    /**
     * `"80، 1104 "` → `"80,1104"`.
     *
     * ===========================================================================
     * WHY THIS IS NOT COSMETIC
     * ===========================================================================
     * Magento resolves a multiselect cell by splitting it on its separator and
     * looking each piece up in a map keyed by the option's lower-cased label
     * (ImportExport's Product\Type\AbstractType::_prepareAttributes()). The
     * split is a bare `explode(',', ...)` — NOTHING TRIMS THE PIECES — so a
     * perfectly reasonable `80, 1104` asks for an option called `" 1104"`,
     * finds none, and the whole upload is refused with "contains incorrect
     * value" against a cell that looks right on screen.
     *
     * The export never writes those spaces, so an untouched sheet round-trips
     * either way. This is for the admin who types a second model into a cell,
     * which is the entire point of the Model column being a list
     * (Spartrak_Catalog's AllowManyModelsPerProduct).
     *
     * The Arabic comma is accepted as a separator for the same reason the
     * image and category cells accept it: it is what an Arabic keyboard
     * produces, and refusing it would be refusing the admin's own keyboard.
     * Output is always Magento's own separator.
     */
    private function multiselectCell(string $value): string
    {
        return implode(',', array_filter(
            array_map('trim', preg_split('/[,،]/u', $value) ?: []),
            static fn (string $label): bool => $label !== ''
        ));
    }

    /**
     * "67, 11" → "11,67". Commas, Arabic commas, semicolons, spaces and line
     * breaks all separate ids; Arabic-Indic digits are read as digits. An id
     * that is not a category in this store is an error, never a new category.
     *
     * @param array{code: string, attribute: ?string, kind: string, label: string} $column
     * @param array<int, string> $errors
     */
    private function categoryIds(array $column, string $value, int $rowNumber, array &$errors): string
    {
        $ids = [];

        foreach (preg_split('/[\s,،;؛]+/u', $this->numerals->toLatinDigits($value), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
            if (preg_match('/^\d+$/', $token) !== 1 || !$this->categoryLinks->exists((int) $token)) {
                $errors[] = (string) __(
                    'Row %1, "%2": "%3" is not the ID of a category in this store.',
                    $rowNumber,
                    $column['label'],
                    $token
                );

                continue;
            }

            $ids[(int) $token] = (int) $token;
        }

        ksort($ids);

        return implode(',', $ids);
    }

    /**
     * Every file is validated first and only then is any of them imported:
     * one bad row in either and nothing goes in. Each file's own writes
     * (categories, photos, removed photos) go in straight after its import
     * and before its reindex, so the storefront picks them up in the same
     * pass. The rows that change nothing but those are written last, without
     * Magento's import: their categories are reindexed, their photos only
     * need those products' pages refreshed. With $apply false it stops after
     * validation and records nothing (the preview).
     *
     * @param array<string, array{where: array<int, string>, rows: array<int, array{0: int, 1: array<string, string>}>}> $csvFiles
     *        CSV path => where each of its data rows came from, and the rows
     * @param array<int, array{0: int, 1: array<string, string>}> $ownRows rows written without Magento's import
     * @param array<string, string[]> $remove lower-cased SKU => stored photo paths it loses
     * @return array{imported: bool, created: int, updated: int, errors: array<int, string>}
     */
    private function runImports(
        WriteInterface $var,
        array $csvFiles,
        array $ownRows,
        array $remove,
        string $originalName,
        string $batchId,
        bool $apply
    ): array {
        $imports = [];
        $errors = [];

        foreach ($csvFiles as $csvRelative => $file) {
            $import = $this->newImport($var, $csvRelative, $originalName, $apply);
            $source = ImportAdapter::findAdapterFor($var->getAbsolutePath($csvRelative), $var, ',');
            $valid = $import->validateSource($source);
            $partErrors = $this->errors($import, $file['where']);

            if (!$valid && $partErrors === []) {
                $partErrors[] = (string) __('The sheet did not pass validation. Nothing was imported.');
            }

            $errors = array_merge($errors, $partErrors);
            $imports[] = [$import, $file];
        }

        if ($errors !== [] || !$apply) {
            return ['imported' => false, 'created' => 0, 'updated' => 0, 'errors' => $this->sorted($errors)];
        }

        $created = 0;
        $updated = 0;
        $uploaded = $this->batch->photoFiles($batchId);

        foreach ($imports as [$import, $file]) {
            $import->importSource();
            $errors = array_merge($errors, $this->errors($import, $file['where']));
            $errors = array_merge($errors, $this->tryOwnColumns($file['rows'], $remove, $uploaded)['errors']);

            // Even when the write reported problems, the rows that did go in
            // must reach the storefront: this is where they are reindexed
            // (Plugin\ImportExport\ReindexImportedProducts).
            $import->invalidateIndex();

            $created += (int) $import->getCreatedItemsCount();
            $updated += (int) $import->getUpdatedItemsCount();
        }

        if ($ownRows !== []) {
            $own = $this->tryOwnColumns($ownRows, $remove, $uploaded);
            $errors = array_merge($errors, $own['errors']);
            ['categories' => $categoryProducts, 'photos' => $photoProducts] = $own;

            if ($categoryProducts !== []) {
                $this->reindexer->begin();
                $this->reindexer->add($categoryProducts);
                $this->reindexer->finish();
            }

            $this->reindexer->refreshPages(array_diff($photoProducts, $categoryProducts));
            $updated += count(array_unique([...$categoryProducts, ...$photoProducts]));
        }

        return [
            'imported' => true,
            'created' => $created,
            'updated' => $updated,
            'errors' => $this->sorted($errors),
        ];
    }

    /**
     * writeOwnColumns(), reporting a failure instead of throwing it: by now
     * Magento's import may already have saved product data, and the admin
     * must be told exactly that — not that "nothing was imported". Each
     * writer is one transaction, so what failed left nothing half-written,
     * and uploading the same files again finishes the job safely.
     *
     * @param array<int, array{0: int, 1: array<string, string>}> $rows
     * @param array<string, string[]> $remove
     * @param array<string, string> $uploaded
     * @return array{categories: int[], photos: int[], errors: string[]}
     */
    private function tryOwnColumns(array $rows, array $remove, array $uploaded): array
    {
        try {
            return $this->writeOwnColumns($rows, $remove, $uploaded) + ['errors' => []];
        } catch (\Throwable $e) {
            $this->logger->critical('Excel import: photos or categories could not be saved.', ['exception' => $e]);

            return ['categories' => [], 'photos' => [], 'errors' => [(string) __(
                'The product data was saved, but the photos and categories of %1 rows could not be: %2. Upload the same files again to finish; nothing is duplicated.',
                count($rows),
                $e instanceof LocalizedException ? $e->getMessage() : (string) __('see the system log')
            )]];
        }
    }

    /**
     * The columns this module writes itself, for rows whose products exist
     * by now (a product the import just created included).
     *
     * @param array<int, array{0: int, 1: array<string, string>}> $rows
     * @param array<string, string[]> $remove lower-cased SKU => stored photo paths it loses
     * @param array<string, string> $uploaded lower-cased photo name => absolute path in the batch
     * @return array{categories: int[], photos: int[]} the products whose categories / photos changed
     */
    private function writeOwnColumns(array $rows, array $remove, array $uploaded): array
    {
        $ids = $this->productIds(array_map(static fn (array $row): string => $row[1]['sku'], $rows));
        $photoCells = [];
        $removeById = [];

        foreach ($rows as [, $values]) {
            $sku = mb_strtolower($values['sku']);
            $id = $ids[$sku] ?? null;

            if ($id === null || ($values['store_view_code'] ?? '') !== '') {
                continue;
            }

            $photoCells[$id] = array_intersect_key($values, array_flip([...PhotoRows::ROLES, PhotoRows::MORE, PhotoRows::ALT]));

            if (($remove[$sku] ?? []) !== []) {
                $removeById[$id] = $remove[$sku];
            }
        }

        $categoryProducts = $this->writeCategories($this->categoryCells($rows));
        $photoProducts = $this->photoWriter->write($photoCells, $uploaded);
        $this->galleryLinks->remove($removeById);

        return ['categories' => $categoryProducts, 'photos' => array_values(array_unique([...$photoProducts, ...array_keys($removeById)]))];
    }

    /**
     * Looked up by SKU after the import, so a product it just created has its
     * id. A SKU the import did not write (it reported why) is skipped.
     *
     * @param array<string, int[]> $categories SKU => complete category id list
     * @return int[] the products written
     */
    private function writeCategories(array $categories): array
    {
        if ($categories === []) {
            return [];
        }

        $ids = $this->productIds(array_map('strval', array_keys($categories)));
        $links = [];

        foreach ($categories as $sku => $categoryIds) {
            $id = $ids[mb_strtolower((string) $sku)] ?? null;

            if ($id !== null) {
                $links[$id] = $categoryIds;
            }
        }

        $this->categoryLinks->replace($links);

        return array_keys($links);
    }

    /**
     * @param bool $recordHistory false for a preview, which is not an import
     */
    private function newImport(
        WriteInterface $var,
        string $csvRelative,
        string $originalName,
        bool $recordHistory
    ): Import {
        $data = [
            'entity' => 'catalog_product',
            'behavior' => Import::BEHAVIOR_APPEND,
            Import::FIELD_NAME_VALIDATION_STRATEGY => ProcessingErrorAggregatorInterface::VALIDATION_STRATEGY_STOP_ON_ERROR,
            Import::FIELD_NAME_ALLOWED_ERROR_COUNT => 0,
            Import::FIELD_FIELD_SEPARATOR => ',',
            Import::FIELD_FIELD_MULTIPLE_VALUE_SEPARATOR => Import::DEFAULT_GLOBAL_MULTI_VALUE_SEPARATOR,
            Import::FIELD_EMPTY_ATTRIBUTE_VALUE_CONSTANT => self::EMPTY_VALUE,
        ];

        if ($recordHistory) {
            $data['_import_history_id'] = $this->recordHistory($var, $csvRelative, $originalName)->getId();
        }

        /** @var Import $import */
        $import = $this->importFactory->create();
        $import->setData($data);

        return $import;
    }

    /**
     * The two files interleave sheet rows; the admin reads the list top to
     * bottom against the sheet, so it is put back in row order.
     *
     * @param array<int, string> $errors
     * @return array<int, string>
     */
    private function sorted(array $errors): array
    {
        $errors = array_values(array_unique($errors));
        sort($errors, SORT_NATURAL);

        return $errors;
    }

    /**
     * The import's own messages, with its 0-based data-row index turned back
     * into where the admin finds the row: "Row 12" of the sheet, or "SKU 0001"
     * for a product given only photos.
     *
     * @param array<int, string> $where
     * @return array<int, string>
     */
    private function errors(Import $import, array $where): array
    {
        $messages = [];

        foreach ($import->getErrorAggregator()->getAllErrors() as $error) {
            $index = $error->getRowNumber();
            $prefix = $index !== null && isset($where[$index])
                ? $where[$index] . ($error->getColumnName() ? ', "' . $error->getColumnName() . '"' : '') . ': '
                : '';
            $messages[] = $prefix . $error->getErrorMessage();
        }

        return array_values(array_unique($messages));
    }

    /**
     * An entry in System > Data Transfer > Import History, with a copy of the
     * CSV that was imported — the same record the native import keeps.
     */
    private function recordHistory(WriteInterface $var, string $csvRelative, string $originalName): History
    {
        $safeName = preg_replace('/[^A-Za-z0-9_.-]/', '_', pathinfo($originalName, PATHINFO_FILENAME)) ?: 'products';
        $copyName = time() . '_' . $safeName . '.csv';
        $var->copyFile($csvRelative, Import::IMPORT_HISTORY_DIR . $copyName);

        $history = $this->historyFactory->create();
        $history->addReport($copyName);

        return $history;
    }

    /**
     * @param array<int, string> $cells
     */
    private function isEmpty(array $cells): bool
    {
        foreach ($cells as $cell) {
            if (trim($cell) !== '') {
                return false;
            }
        }

        return true;
    }
}
