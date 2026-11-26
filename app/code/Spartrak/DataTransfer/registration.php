<?php
/**
 * Spartrak_DataTransfer — Excel (.xlsx) in and out of the admin, Arabic-first.
 *
 *   Catalog > Products > Actions > "Export to Excel"
 *       the selected / filtered products, one row each, in the columns an
 *       admin edits in bulk; follows the grid's store-view filter so the
 *       Arabic store view's own names and descriptions can be edited.
 *   Catalog > Inventory > Excel Product Import
 *       the same sheet back in. Converted to CSV and run through Magento's
 *       OWN import engine — native validation, error report, indexing.
 *   Sales > Orders > Export > "Excel (order details)"
 *       one row per ordered item, with the order, customer, delivery /
 *       pickup and payment details beside it.
 *
 * See README.md.
 */

\Magento\Framework\Component\ComponentRegistrar::register(
    \Magento\Framework\Component\ComponentRegistrar::MODULE,
    'Spartrak_DataTransfer',
    __DIR__
);
