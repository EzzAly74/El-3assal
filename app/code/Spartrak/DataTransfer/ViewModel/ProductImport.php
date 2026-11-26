<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\DataTransfer\ViewModel;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Serialize\Serializer\JsonHexTag;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Spartrak\DataTransfer\Model\Photo\PhotoRules;
use Spartrak\DataTransfer\Model\Photo\UploadBatch;

/**
 * The import page's data: a fresh upload batch for this visit, the URLs its
 * script talks to, and the photo rules spelled out for the content team.
 *
 * Every page load starts a new batch, so two tabs never share one and
 * "start over" is a reload. The script receives its config as JSON escaped
 * for an HTML context (JsonHexTag), never as concatenated markup.
 */
class ProductImport implements ArgumentInterface
{
    private ?string $batchId = null;

    public function __construct(
        private readonly UploadBatch $batch,
        private readonly PhotoRules $rules,
        private readonly UrlInterface $url,
        private readonly FormKey $formKey,
        private readonly JsonHexTag $json
    ) {
    }

    public function batchId(): string
    {
        return $this->batchId ??= $this->batch->create();
    }

    public function applyUrl(): string
    {
        return $this->url->getUrl('spartrak_datatransfer/product/importPost');
    }

    /**
     * @return string[] the photo rules, one sentence each
     */
    public function photoRules(): array
    {
        $rules = [
            (string) __('Name each photo after its product\'s SKU: 0001.jpg is the main photo, 0001-2.jpg, 0001-3.jpg… (or 0001_2.jpg, 0001_3.jpg…) are more photos of the same product.'),
            (string) __('JPG, PNG or WebP. Latin letters, digits, "-" and "_" only in the name.'),
        ];

        $largest = $this->rules->largestKept();

        if ($largest !== null) {
            $rules[] = (string) __('Larger photos are scaled down to %1×%2 automatically.', $largest[0], $largest[1]);
        }

        $sharp = $this->rules->smallestSharp();

        if ($sharp > 0) {
            $rules[] = (string) __('Use photos at least %1×%1 pixels, or they will look blurry on the product page.', $sharp);
        }

        $rules[] = (string) __('The main photo is used everywhere: product page, listings, cart and swatch. Its alt text is the product name unless the sheet gives one.');

        return $rules;
    }

    public function scriptConfig(): string
    {
        return $this->json->serialize([
            'batch' => $this->batchId(),
            'formKey' => $this->formKey->getFormKey(),
            'uploadUrl' => $this->url->getUrl('spartrak_datatransfer/product/upload'),
            'previewUrl' => $this->url->getUrl('spartrak_datatransfer/product/preview'),
            'removeUrl' => $this->url->getUrl('spartrak_datatransfer/product/removePhoto'),
            'photoExtensions' => array_keys(PhotoRules::TYPES),
        ]);
    }
}
