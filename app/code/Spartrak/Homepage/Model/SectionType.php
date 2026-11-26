<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Homepage\Model;

/**
 * The renderer types a homepage section can take.
 *
 * A section's `type` is the ONLY thing that decides which template renders
 * it. Everything else — title, order, enabled state, the category it reads
 * from, the banners hanging off it — is shared column data, which is what
 * makes "add another banner section" a dashboard row rather than a deploy.
 *
 * Adding a type is three edits: a constant here, a case in
 * Block\Sections::getTemplateFor(), and the template itself. Nothing else in
 * the module needs to know the list.
 */
final class SectionType
{
    /**
     * One or more admin-managed images. ONE enabled image renders as a plain
     * static banner; TWO OR MORE render as a carousel — see
     * Block\Section\Banner::isCarousel().
     */
    public const BANNER = 'banner';

    /**
     * Admin-picked categories shown as tiles with a static, theme-owned
     * visual per tile (Figma node 595:15067, "الفئات الأكثر بحثا").
     */
    public const CATEGORY_TILES = 'category_tiles';

    /**
     * Real products from one admin-chosen category, in the shared product
     * carousel (Figma 595:15115 "الأكثر مبيعا", 595:14586 "عروض مميزه").
     */
    public const PRODUCT_CAROUSEL = 'product_carousel';

    /**
     * Same product source as PRODUCT_CAROUSEL, rendered with the video
     * treatment from Figma 595:14821 ("شاهد المنتج، وأحكم بنفسك").
     */
    public const PRODUCT_VIDEO_CAROUSEL = 'product_video_carousel';

    /**
     * The SPLIT form of a product section (Figma 595:15329): the same
     * category-driven rail, narrowed to sit beside a promo panel carrying a
     * badge, headline, body text, artwork and a CTA.
     *
     * Figma draws "عروض مميزه" BOTH ways - as a plain full-width rail
     * (595:14586) and like this. They are one component with two layouts, so
     * this is a second TYPE over the same product source, not a second
     * product section: switching a section between the two is a dropdown in
     * the dashboard and keeps its category, limit and headings.
     */
    public const PRODUCT_PROMO_CAROUSEL = 'product_promo_carousel';

    /**
     * The brand rail, "تصفح جميع الماركات" (Figma 695:46254).
     *
     * Reads the SAME admin-managed source as the header's brand pane, so a
     * brand added in Stores > Attributes appears in both places at once and a
     * tile here navigates exactly where the header navigates.
     */
    public const BRAND_CAROUSEL = 'brand_carousel';

    /**
     * The manufacturer strip, "تصفح حسب المصنع": the brand rail's component
     * over Magento's `manufacturer` attribute (its options and their visual
     * swatch images), each tile linking to that manufacturer's filter.
     */
    public const MANUFACTURER_CAROUSEL = 'manufacturer_carousel';

    /**
     * The cascading "بتدور علي ايه؟" finder (Figma 595:15843): brand plus a
     * three-level category drill-down, each level populated from the one
     * above.
     */
    public const CASCADE_SEARCH = 'cascade_search';

    /**
     * Types whose content comes from a category product query.
     *
     * @return string[]
     */
    public static function productTypes(): array
    {
        return [self::PRODUCT_CAROUSEL, self::PRODUCT_VIDEO_CAROUSEL, self::PRODUCT_PROMO_CAROUSEL];
    }

    /**
     * @return string[]
     */
    public static function all(): array
    {
        return [
            self::BANNER,
            self::CATEGORY_TILES,
            self::PRODUCT_CAROUSEL,
            self::PRODUCT_VIDEO_CAROUSEL,
            self::PRODUCT_PROMO_CAROUSEL,
            self::BRAND_CAROUSEL,
            self::MANUFACTURER_CAROUSEL,
            self::CASCADE_SEARCH,
        ];
    }
}
