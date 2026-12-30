<?php

declare(strict_types=1);

/**
 * Copyright 2026-2026 Horde LLC (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (BSD). If you
 * did not receive this file, see http://www.horde.org/licenses/bsd.
 *
 * @category  Horde
 * @copyright 2026-2026 Horde LLC
 * @license   http://www.horde.org/licenses/bsd BSD
 * @package   Injector
 */

namespace Horde\Injector\Test\Unit;

use Horde\Injector\CircularDependencyException;
use Horde\Injector\Binder;
use Horde\Injector\Injector;
use Horde\Injector\NotFoundException;
use Horde\Injector\TopLevel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(Injector::class)]
class CircularDependencyTest extends TestCase
{
    public function testDirectCircularDependencyDetected(): void
    {
        $injector = new Injector(new TopLevel());

        $this->expectException(CircularDependencyException::class);
        $this->expectExceptionMessage('Circular dependency detected');
        $this->expectExceptionMessage('CircularA');
        $this->expectExceptionMessage('CircularB');

        $injector->get(CircularA::class);
    }

    public function testSelfReferenceDetected(): void
    {
        $injector = new Injector(new TopLevel());

        $this->expectException(CircularDependencyException::class);
        $this->expectExceptionMessage('Circular dependency detected');
        $this->expectExceptionMessage('SelfReferencing');

        $injector->get(SelfReferencing::class);
    }

    public function testLongCircularChainDetected(): void
    {
        $injector = new Injector(new TopLevel());

        $this->expectException(CircularDependencyException::class);
        $this->expectExceptionMessage('Circular dependency detected');
        $this->expectExceptionMessage('ChainA');
        $this->expectExceptionMessage('ChainB');
        $this->expectExceptionMessage('ChainC');

        $injector->get(ChainA::class);
    }

    public function testNonCircularDependencyWorks(): void
    {
        $injector = new Injector(new TopLevel());

        // This should work fine - no circular dependency
        $service = $injector->get(LinearA::class);

        $this->assertInstanceOf(LinearA::class, $service);
    }

    public function testRegisteredInstanceCanBeResolvedDuringItsCreation(): void
    {
        $injector = new Injector(new TopLevel());
        $binder = new EarlyRegisteredBinder();
        $injector->addBinder(stdClass::class, $binder);

        $instance = $injector->get(stdClass::class);

        $this->assertSame($instance, $binder->resolved);
        $this->assertSame($instance, $injector->get(stdClass::class));
    }

    public function testResolutionStackCleanedUpAfterSuccess(): void
    {
        $injector = new Injector(new TopLevel());

        // First resolution should work
        $service1 = $injector->get(LinearA::class);
        $this->assertInstanceOf(LinearA::class, $service1);

        // Second resolution should work (stack was cleaned up)
        $service2 = $injector->get(LinearA::class);
        $this->assertInstanceOf(LinearA::class, $service2);

        // Should get same instance (cached)
        $this->assertSame($service1, $service2);
    }

    public function testResolutionStackCleanedUpAfterException(): void
    {
        $injector = new Injector(new TopLevel());

        // First attempt fails with circular dependency
        try {
            $injector->get(CircularA::class);
            $this->fail('Should have thrown CircularDependencyException');
        } catch (CircularDependencyException $e) {
            $this->assertStringContainsString('Circular dependency detected', $e->getMessage());
        }

        // Second attempt should also fail with same error (stack was cleaned up)
        try {
            $injector->get(CircularA::class);
            $this->fail('Should have thrown CircularDependencyException');
        } catch (CircularDependencyException $e) {
            $this->assertStringContainsString('Circular dependency detected', $e->getMessage());
        }
    }

    /**
     * Verify that a PHP Error (TypeError) thrown during construction
     * does not leave the resolution stack polluted, which would cause
     * a false circular dependency on the next call.
     */
    public function testResolutionStackCleanedUpAfterPhpError(): void
    {
        $injector = new Injector(new TopLevel());

        // First attempt: constructor throws TypeError, should be wrapped
        try {
            $injector->get(ThrowsTypeError::class);
            $this->fail('Should have thrown NotFoundException');
        } catch (NotFoundException $e) {
            $this->assertStringContainsString('Cannot create', $e->getMessage());
        }

        // Second attempt: should get the same NotFoundException, NOT a
        // CircularDependencyException (which would indicate a leaked stack)
        try {
            $injector->get(ThrowsTypeError::class);
            $this->fail('Should have thrown NotFoundException');
        } catch (CircularDependencyException $e) {
            $this->fail(
                'Got CircularDependencyException on retry — resolution stack was not cleaned up after TypeError'
            );
        } catch (NotFoundException $e) {
            $this->assertStringContainsString('Cannot create', $e->getMessage());
        }
    }

    /**
     * Verify that an Error during a dependency resolution does not
     * pollute the stack for the parent class either.
     */
    public function testResolutionStackCleanedUpAfterDependencyPhpError(): void
    {
        $injector = new Injector(new TopLevel());

        // DependsOnTypeErrorClass depends on ThrowsTypeError which throws
        try {
            $injector->get(DependsOnTypeErrorClass::class);
            $this->fail('Should have thrown NotFoundException');
        } catch (NotFoundException $e) {
            // Expected
        }

        // Neither class should be stuck on the resolution stack
        try {
            $injector->get(DependsOnTypeErrorClass::class);
            $this->fail('Should have thrown NotFoundException');
        } catch (CircularDependencyException $e) {
            $this->fail(
                'Got CircularDependencyException on retry — resolution stack leak from dependency Error'
            );
        } catch (NotFoundException $e) {
            $this->assertStringContainsString('Cannot create', $e->getMessage());
        }
    }
}

class EarlyRegisteredBinder implements Binder
{
    public ?stdClass $resolved = null;

    public function create(Injector $injector): stdClass
    {
        $instance = new stdClass();
        $injector->setInstance(stdClass::class, $instance);
        $this->resolved = $injector->get(stdClass::class);
        return $instance;
    }

    public function equals(Binder $binder): bool
    {
        return $binder === $this;
    }
}

// Test fixtures - Circular dependencies
class CircularA
{
    public function __construct(CircularB $b) {}
}

class CircularB
{
    public function __construct(CircularA $a) {}
}

class SelfReferencing
{
    public function __construct(SelfReferencing $self) {}
}

class ChainA
{
    public function __construct(ChainB $b) {}
}

class ChainB
{
    public function __construct(ChainC $c) {}
}

class ChainC
{
    public function __construct(ChainA $a) {}
}

// Test fixtures - Linear (non-circular) dependencies
class LinearA
{
    public function __construct(LinearB $b) {}
}

class LinearB
{
    public function __construct(LinearC $c) {}
}

class LinearC
{
    public function __construct() {}
}

// Test fixtures - PHP Error during construction
class ThrowsTypeError
{
    public function __construct()
    {
        throw new \TypeError('Simulated type error during construction');
    }
}

class DependsOnTypeErrorClass
{
    public function __construct(ThrowsTypeError $dep) {}
}
