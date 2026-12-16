<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\VerificationCode\Test\Integration\Model;

use Hryvinskyi\VerificationCode\Api\VerificationStatus;
use Hryvinskyi\VerificationCode\Model\StoredCode;
use Magento\Framework\ObjectManager\Config\Compiled as CompiledConfig;
use Magento\Framework\ObjectManager\ConfigInterface;
use Magento\Framework\ObjectManager\Factory\Compiled as CompiledFactory;
use Magento\Setup\Module\Di\Code\Reader\ClassReaderDecorator;
use Magento\Setup\Module\Di\Compiler\ArgumentsResolver;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * A store with compiled dependency injection accepts a code nobody has used yet, and refuses a used one
 *
 * The compiled object manager takes a passed argument only when it is set: a null falls back to what the compilation
 * recorded for the parameter, which for a date without a default is a new date, the current moment. The suite itself
 * builds objects with the developer factory, which passes the null on, so this test compiles the constructor
 * arguments the way the compilation does and builds through the compiled factory.
 */
class CompiledFactoryTest extends TestCase
{
    /**
     * @return void
     */
    public function testACodeNobodyUsedIsLiveAndAUsedOneIsRefused(): void
    {
        $now = new \DateTimeImmutable('2026-12-02 10:00:00', new \DateTimeZone('UTC'));

        self::assertNull($this->storedCode($now->modify('+10 minutes'), null)->codeRefusal($now));
        self::assertSame(
            VerificationStatus::Unknown,
            $this->storedCode($now->modify('+10 minutes'), $now->modify('-1 minute'))->codeRefusal($now)
        );
    }

    /**
     * A stored code as the compiled factory builds it
     *
     * @param \DateTimeImmutable $expiresAt
     * @param \DateTimeImmutable|null $consumedAt
     * @return StoredCode
     */
    private function storedCode(\DateTimeImmutable $expiresAt, ?\DateTimeImmutable $consumedAt): StoredCode
    {
        $code = $this->compiledFactory(StoredCode::class)->create(StoredCode::class, [
            'codeId' => 1,
            'subject' => 'ann@example.com',
            'codeHash' => 'hash',
            'attempts' => 0,
            'maxAttempts' => 1,
            'expiresAt' => $expiresAt,
            'consumedAt' => $consumedAt,
        ]);
        self::assertInstanceOf(StoredCode::class, $code);

        return $code;
    }

    /**
     * The compiled factory, holding the constructor arguments of one class as the compilation records them
     *
     * @param class-string $className Class to compile the arguments of
     * @return CompiledFactory
     */
    private function compiledFactory(string $className): CompiledFactory
    {
        $objectManager = Bootstrap::getObjectManager();
        $config = $objectManager->get(ConfigInterface::class);
        self::assertInstanceOf(ConfigInterface::class, $config);
        $classReader = $objectManager->get(ClassReaderDecorator::class);
        self::assertInstanceOf(ClassReaderDecorator::class, $classReader);
        $constructor = $classReader->getConstructor($className);
        self::assertNotNull($constructor, $className . ' declares no constructor to compile');
        $resolver = new ArgumentsResolver($config);

        return new CompiledFactory(new CompiledConfig([
            'arguments' => [$className => $resolver->getResolvedConstructorArguments($className, $constructor)],
        ]));
    }
}
