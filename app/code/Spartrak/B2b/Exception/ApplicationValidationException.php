<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Exception;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;

/**
 * Several field errors at once.
 *
 * Figma's Step 3 error state (1618:52193) shows three fields failing together
 * — company name empty, tax card too short, email malformed. Throwing on the
 * first one would make the shopper fix and resubmit three times to learn what
 * one response could have told them. The message is the first error, so a
 * caller that only knows LocalizedException still shows something true.
 */
class ApplicationValidationException extends LocalizedException
{
    /**
     * @param array<string, Phrase|string> $errors field => message
     */
    public function __construct(
        private readonly array $errors,
        ?\Exception $cause = null
    ) {
        $first = reset($errors);

        parent::__construct(
            $first instanceof Phrase ? $first : __((string) ($first ?: 'Please check the highlighted fields.')),
            $cause
        );
    }

    /**
     * @return array<string, string> field => translated message
     */
    public function getErrors(): array
    {
        return array_map(static fn ($message): string => (string) $message, $this->errors);
    }
}
