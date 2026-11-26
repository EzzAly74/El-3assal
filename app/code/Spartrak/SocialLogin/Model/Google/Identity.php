<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\SocialLogin\Model\Google;

/**
 * The Google account that signed in, as its validated ID token describes it.
 */
class Identity
{
    public function __construct(
        public readonly string $subject,
        public readonly string $email,
        public readonly bool $emailVerified,
        public readonly string $givenName,
        public readonly string $familyName,
        public readonly string $name
    ) {
    }
}
