<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Catalog\Model\BrandModel;

use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Attribute as AttributeResource;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute as EavAttribute;
use Magento\Framework\Exception\LocalizedException;

/**
 * Adds new options to the `model` attribute — for a brand/model sheet that
 * names models the store does not have yet.
 *
 * ===========================================================================
 * WHY NOT AttributeOptionManagementInterface::add()
 * ===========================================================================
 * It is the obvious service contract, and it is wrong for THIS attribute.
 * Before adding, it asks the source model getOptionId($label), and
 * Eav\Model\Entity\Attribute\Source\Table matches the label against each
 * option's ID as well as its text. Model names are numbers ("80", "105",
 * "1004"), so "80" collides with whichever option has option_id 80 — of ANY
 * attribute's numbering, since option ids are global — and the add is refused
 * ("already exists"), or the wrong id is handed back.
 *
 * So this goes one layer down, to the mechanism that service itself and the
 * admin's Manage Options save both end in: the attribute's `option` payload,
 * saved by the attribute resource model. All new options are written in ONE
 * save, however many the sheet names.
 */
class ModelOptionCreator
{
    public function __construct(
        private readonly ProductAttributeRepositoryInterface $attributeRepository,
        private readonly AttributeResource $attributeResource,
        private readonly OptionLabels $optionLabels
    ) {
    }

    /**
     * @param string[] $labels admin labels of the options to add; the caller has
     *                         already checked none of them exists
     * @return array<string, int> normalised label => new option id
     * @throws LocalizedException
     */
    public function create(array $labels): array
    {
        $unique = [];

        foreach ($labels as $label) {
            $label = trim((string) preg_replace('/\s+/u', ' ', $label));
            $key = OptionLabels::normalise($label);

            if ($key !== '' && !isset($unique[$key])) {
                $unique[$key] = $label;
            }
        }

        if ($unique === []) {
            return [];
        }

        $attribute = $this->attributeRepository->get(OptionLabels::MODEL);

        if (!$attribute instanceof EavAttribute) {
            throw new LocalizedException(__('The product attribute "%1" does not exist.', OptionLabels::MODEL));
        }

        $sortOrder = count($this->optionLabels->options(OptionLabels::MODEL));
        $payload = ['value' => [], 'order' => []];
        $index = 0;

        foreach ($unique as $label) {
            $key = 'option_' . $index;
            $index++;
            $payload['value'][$key] = [0 => $label];
            $payload['order'][$key] = ++$sortOrder;
        }

        $attribute->setData('option', $payload);

        try {
            $this->attributeResource->save($attribute);
        } catch (\Exception $exception) {
            throw new LocalizedException(
                __('The new models could not be added: %1', $exception->getMessage()),
                $exception
            );
        }

        $this->optionLabels->reset(OptionLabels::MODEL);
        $created = [];

        foreach ($unique as $key => $label) {
            $id = $this->optionLabels->find(OptionLabels::MODEL, $label);

            if ($id === null) {
                throw new LocalizedException(__('The model "%1" was added but could not be read back.', $label));
            }

            $created[$key] = $id;
        }

        return $created;
    }
}
