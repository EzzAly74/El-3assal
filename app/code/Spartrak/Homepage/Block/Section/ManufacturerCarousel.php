<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Homepage\Block\Section;

/**
 * "تصفح حسب المصنع" — the manufacturer strip.
 *
 * The business asked for "the same as the Brand Strip, but the Manufacturer
 * attribute instead of brands", so it IS the brand strip: same block logic,
 * same template (section/brand-carousel.phtml), same carousel widget and the
 * same tile component. Only the data source differs, and that is injected in
 * etc/di.xml — Spartrak\Catalog\ViewModel\ManufacturerNavigation, the brand
 * navigation class configured for Magento's `manufacturer` attribute.
 *
 * A real (empty) subclass rather than a DI virtual type because the section
 * renderer map instantiates blocks by class name through the layout, and a
 * concrete class keeps that path free of virtual-type resolution surprises.
 */
class ManufacturerCarousel extends BrandCarousel
{
}
