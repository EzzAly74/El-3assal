<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\ViewModel;

use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Spartrak\Rfq\Model\Config;
use Spartrak\Rfq\Model\File\UploadValidator;
use Spartrak\Rfq\Model\Storefront\Flash;

/**
 * «طلب عرض سعر» (Figma A1–A3): the Excel file, the note, and — once, after a
 * successful send — the «تم إرسال طلبك» dialog.
 */
class RequestForm implements ArgumentInterface
{
    private ?bool $justSent = null;

    private ?string $keptNote = null;

    public function __construct(
        private readonly Config $config,
        private readonly Flash $flash,
        private readonly UrlInterface $url
    ) {
    }

    public function getSubmitUrl(): string
    {
        return $this->url->getUrl('rfq/request/submit', ['_secure' => true]);
    }

    public function getListUrl(): string
    {
        return $this->url->getUrl('rfq/quote', ['_secure' => true]);
    }

    public function getMaxFileMb(): int
    {
        return $this->config->maxFileMb();
    }

    /**
     * The file picker's filter. The server checks the content regardless.
     */
    public function getAccept(): string
    {
        return implode(',', array_merge(
            array_map(static fn (string $extension): string => '.' . $extension, array_keys(UploadValidator::ALLOWED[UploadValidator::KIND_REQUEST])),
            [
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/vnd.ms-excel',
            ]
        ));
    }

    public function wasJustSent(): bool
    {
        return $this->justSent ??= $this->flash->consume(Flash::SENT) !== '';
    }

    public function getKeptNote(): string
    {
        return $this->keptNote ??= $this->flash->consume(Flash::NOTE);
    }

    /**
     * @return array<string, mixed>
     */
    public function getScriptConfig(): array
    {
        return [
            'maxBytes' => $this->config->maxFileBytes(),
            'extensions' => array_keys(UploadValidator::ALLOWED[UploadValidator::KIND_REQUEST]),
            'openSent' => $this->wasJustSent(),
        ];
    }
}
