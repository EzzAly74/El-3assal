<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\SocialLogin\Test\Unit\Model;

use Magento\Config\Model\Config\Backend\Encrypted;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Encryption\Encryptor;
use Magento\Framework\Encryption\KeyValidator;
use Magento\Framework\Math\Random;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\TestCase;
use Spartrak\SocialLogin\Model\Config;

/**
 * @covers \Spartrak\SocialLogin\Model\Config
 */
class ConfigTest extends TestCase
{
    /**
     * The stored secret goes through what ScopeConfig really does with a
     * config.xml backend_model="Encrypted" field — Encrypted::processValue(),
     * a decrypt — with the REAL encryptor. The secret Google receives must be
     * the one the admin typed, not decrypted twice.
     */
    public function testSecretIsTheOneTheAdminSaved(): void
    {
        $deployment = $this->createMock(DeploymentConfig::class);
        $deployment->method('get')->willReturn('0123456789abcdef0123456789abcdef');
        $encryptor = new Encryptor(new Random(), $deployment, new KeyValidator());

        /** @var Encrypted $backend */
        $backend = (new ObjectManager($this))->getObject(Encrypted::class, ['encryptor' => $encryptor]);
        $stored = $encryptor->encrypt('GOCSPX-example-secret');

        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnMap([
            ['spartrak_social/google/client_id', 'store', null, 'client.apps.googleusercontent.com'],
            ['spartrak_social/google/client_secret', 'store', null, $backend->processValue($stored)],
        ]);
        $scopeConfig->method('isSetFlag')->willReturn(true);

        $config = new Config($scopeConfig);

        self::assertSame('GOCSPX-example-secret', $config->getGoogleClientSecret());
        self::assertTrue($config->isGoogleEnabled());
    }
}
