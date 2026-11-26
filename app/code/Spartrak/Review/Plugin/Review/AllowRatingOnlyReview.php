<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Review\Plugin\Review;

use Magento\Review\Model\Review;

/**
 * Lets a shopper rate a product with stars alone, without writing a comment.
 *
 * ===========================================================================
 * WHAT CORE REFUSES, AND WHY THAT IS WRONG HERE
 * ===========================================================================
 * `Review::validate()` rejects any review with an empty `detail` ("Please enter
 * a review") or an empty `title` ("Please enter a review summary"). The title
 * on this storefront is derived from the comment (see
 * SupplyFieldsFigmaDoesNotCollect), so with no comment both rules fire.
 *
 * The business rule is the opposite: the STAR is the review, the comment is
 * optional. A shopper who taps four stars and leaves has given the store
 * exactly the signal the rating histogram exists to collect.
 *
 * ===========================================================================
 * WHAT IS RELAXED — AND WHAT IS NOT
 * ===========================================================================
 * Only the comment-shaped rules, and only when the review actually carries a
 * star. Precisely:
 *
 *   - `detail` is empty AND `ratings` holds at least one vote  ->  the
 *     review is valid if it has a nickname. Core's nickname rule still
 *     applies, so an anonymous rating is still refused.
 *   - anything else  ->  core's verdict, untouched. A review with neither a
 *     comment nor a star is still refused with core's own message.
 *
 * It is an `after` plugin that re-decides, rather than one that filters
 * core's error list by message text: matching on a translatable Phrase would
 * break the day core rewords it, silently.
 *
 * Scoped to `frontend` (etc/frontend/di.xml). The admin's review form and the
 * GraphQL `createProductReview` mutation keep core's rules unchanged.
 *
 * The empty `title` and `detail` reach the database as '' (both columns are
 * NOT NULL, and '' satisfies that) — SupplyFieldsFigmaDoesNotCollect writes
 * them onto the request for a rating-only post.
 */
class AllowRatingOnlyReview
{
    /**
     * @param Review $subject
     * @param bool|array $result
     * @return bool|array
     */
    public function afterValidate(Review $subject, $result)
    {
        if ($result === true || !self::isRatingOnly($subject->getData())) {
            return $result;
        }

        if (trim((string) $subject->getNickname()) === '') {
            return [__('Please enter a nickname.')];
        }

        return true;
    }

    /**
     * A post with at least one star and no comment.
     *
     * Public and static so the request-side plugin applies the identical test
     * — the two must never disagree about what a rating-only review is.
     *
     * @param array<string, mixed> $data the review post value
     */
    public static function isRatingOnly(array $data): bool
    {
        if (trim((string) ($data['detail'] ?? '')) !== '') {
            return false;
        }

        $ratings = $data['ratings'] ?? [];

        if (!is_array($ratings)) {
            return false;
        }

        foreach ($ratings as $optionId) {
            if ((int) $optionId > 0) {
                return true;
            }
        }

        return false;
    }
}
