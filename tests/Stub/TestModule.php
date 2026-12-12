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

namespace ZEngine\Stub;

use ZEngine\Core;
use ZEngine\EngineExtension\AbstractModule;

class TestModule extends AbstractModule
{
    public static bool $persistent = false;

    public static function targetPersistent(): bool
    {
        return self::$persistent;
    }

    public static function targetApiVersion(): int
    {
        // The running engine's ZEND_MODULE_API_NO, as every loaded module carries it
        $core = Core::cast('zend_module_entry *', Core::$modules->find('core')->getRawPointer());

        return $core->zend_api;
    }

    public static function targetDebug(): bool
    {
        return ZEND_DEBUG_BUILD;
    }

    public static function targetThreadSafe(): bool
    {
        return ZEND_THREAD_SAFE;
    }

    public static function globalType(): ?string
    {
        return null;
    }
}
