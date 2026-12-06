<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Plugin;

use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\Http\Context as HttpContext;
use Spartrak\B2bStorefront\Model\ApplicationState;

/**
 * Puts "has joined" — submitted a business application, or already shops in
 * a business group (Model\ApplicationState::hasJoined()) — into the HTTP context, so the
 * full-page cache keeps a separate copy of the header for those shoppers and
 * the Join button can be rendered server-side — no JavaScript toggle, so no
 * flash of a button that then disappears and shifts the header (CLS).
 *
 * The default is 0 and is passed as the context DEFAULT: a value equal to its
 * default is left out of the vary string, so guests and ordinary retail
 * shoppers share exactly the cache entries they share today. Only applicants
 * and business accounts get a variation.
 *
 * sortOrder 6 (etc/frontend/di.xml): after Plugin\SyncCustomerGroup (5), so
 * a group an admin changed a moment ago is the group judged here.
 *
 * Same shape and hook as Magento_Customer's own ContextPlugin, which puts the
 * customer group and login state into the context the same way.
 */
class ApplicationStateContext
{
    public const CONTEXT_KEY = 'spartrak_b2b_submitted';

    public function __construct(
        private readonly HttpContext $httpContext,
        private readonly ApplicationState $applicationState
    ) {
    }

    public function beforeExecute(ActionInterface $subject): void
    {
        $this->httpContext->setValue(
            self::CONTEXT_KEY,
            $this->applicationState->hasJoined() ? 1 : 0,
            0
        );
    }
}
