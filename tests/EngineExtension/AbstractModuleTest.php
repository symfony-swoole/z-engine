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

namespace ZEngine\EngineExtension;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use ZEngine\Core;
use ZEngine\Stub\TestModule;

class AbstractModuleTest extends TestCase
{
    public static function persistence(): array
    {
        return ['temporary' => [false], 'persistent' => [true]];
    }

    #[DataProvider('persistence')]
    #[RunInSeparateProcess]
    public function testRegisterAndStartup(bool $persistent): void
    {
        TestModule::$persistent = $persistent;
        $module = new TestModule();
        $module->register();
        $module->startup();

        // The engine keeps the registered entry itself: churn the allocator to reuse any freed block
        $entries = [];
        for ($i = 0; $i < 1000; $i++) {
            $entries[] = Core::new('zend_module_entry');
        }
        unset($entries);

        $this->assertTrue(extension_loaded('test'));
        $this->assertSame('test', (new \ReflectionExtension('test'))->getName());
        $this->assertTrue($module->wasModuleStarted());
    }
}
