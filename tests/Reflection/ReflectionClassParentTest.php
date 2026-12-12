<?php
/**
 * Z-Engine framework
 *
 * @copyright Copyright 2019, Lisachenko Alexander <lisachenko.it@gmail.com>
 *
 * This source file is subject to the license that is bundled
 * with this source code in the file LICENSE.
 *
 */
declare(strict_types=1);

namespace ZEngine\Reflection;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use ZEngine\Stub\TestChildClass;
use ZEngine\Stub\TestParentClass;

class ReflectionClassParentTest extends TestCase
{
    #[Group('internal')]
    #[RunInSeparateProcess]
    public function testRemoveParentClassDetachesConstants(): void
    {
        $refClass = new ReflectionClass(TestChildClass::class);
        $refClass->removeParentClass();

        $this->assertFalse(defined(TestChildClass::class . '::PARENT_CONST'));
        $this->assertSame('child-const', constant(TestChildClass::class . '::CHILD_CONST'));
        $this->assertSame('parent-const', constant(TestParentClass::class . '::PARENT_CONST'));
    }

    #[Group('internal')]
    #[RunInSeparateProcess]
    public function testRemoveParentClassDetachesConstructorAndMagicMethods(): void
    {
        $refClass = new ReflectionClass(TestChildClass::class);
        $refClass->removeParentClass();

        $className = $refClass->getName();
        $instance  = new $className();
        $this->assertSame([], TestParentClass::$constructed);
        $this->assertSame('child', $instance->childMethod());

        $this->expectException(\Error::class);
        $this->expectExceptionMessage('could not be converted to string');
        (string) $instance;
    }
}
