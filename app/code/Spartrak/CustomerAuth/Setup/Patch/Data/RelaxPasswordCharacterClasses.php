<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\CustomerAuth\Setup\Patch\Data;

use Magento\Customer\Model\AccountManagement;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Drops the password character-class rule (uppercase / lowercase / symbol).
 *
 * Client decision at handoff: signup and password reset should accept a simple
 * password. The policy is Magento's own `customer/password/
 * required_character_classes_number`, enforced by AccountManagement on every
 * surface, so the change is one config value rather than any code path.
 *
 * etc/config.xml carries the new default for fresh installs. This patch writes
 * it at default scope for installs that already exist, where a value saved
 * from Stores > Configuration would otherwise keep outranking config.xml. It
 * stays an ordinary admin setting afterwards.
 */
class RelaxPasswordCharacterClasses implements DataPatchInterface
{
    public function __construct(
        private readonly WriterInterface $configWriter
    ) {
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }

    public function apply(): self
    {
        $this->configWriter->save(
            AccountManagement::XML_PATH_REQUIRED_CHARACTER_CLASSES_NUMBER,
            '1',
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT,
            0
        );

        return $this;
    }
}
