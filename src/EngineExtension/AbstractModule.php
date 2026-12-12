<?php
/**
 * Z-Engine framework
 *
 * @copyright Copyright 2020, Lisachenko Alexander <lisachenko.it@gmail.com>
 *
 * This source file is subject to the license that is bundled
 * with this source code in the file LICENSE.
 *
 */
declare(strict_types=1);

namespace ZEngine\EngineExtension;

use FFI\CData;
use ZEngine\Core;
use ZEngine\EngineExtension\Hook\ExtensionConstructorHook;
use ZEngine\Reflection\ReflectionExtension;
use ZEngine\Reflection\ReflectionValue;
use ZEngine\Type\ReferenceCountedInterface;
use ZEngine\Type\StringEntry;

abstract class AbstractModule extends ReflectionExtension implements ModuleInterface
{
    /**
     * @see zend_modules.h:MODULE_PERSISTENT
     */
    private const MODULE_PERSISTENT = 1;

    /**
     * @see zend_modules.h:MODULE_TEMPORARY
     */
    private const MODULE_TEMPORARY = 2;

    /**
     * @see zend_types.h:IS_STR_PERMANENT
     */
    private const IS_STR_PERMANENT = 1 << 8;

    /**
     * Unique name of this module
     */
    private string $moduleName;

    /**
     * Module constructor.
     *
     * @param string|null $moduleName Module name (optional). If not set, class name will be used as module name
     */
    final public function __construct(?string $moduleName = null)
    {
        $this->moduleName = $moduleName ?? self::detectModuleName();

        // if module is already registered, then we can use it immediately
        if ($this->isModuleRegistered()) {
            parent::__construct($this->moduleName);
        }
    }

    /**
     * Returns the unique name of this module
     */
    final public function getName(): string
    {
        return $this->moduleName;
    }

    /**
     * Checks if this module loaded or not
     */
    final public function isModuleRegistered(): bool
    {
        return extension_loaded($this->moduleName);
    }

    /**
     * Performs registration of this module in the engine
     */
    final public function register(): void
    {
        if ($this->isModuleRegistered()) {
            throw new \RuntimeException('Module ' . $this->moduleName . ' was already registered.');
        }

        // zend_register_module_ex() stores THIS pointer in the module registry (zend_hash_add_ptr, no copy),
        // so the entry must outlive this method: unowned, and persistent for a persistent module
        $module     = Core::new('zend_module_entry', false, static::targetPersistent());
        $moduleName = $this->moduleName;
        $nameLength = strlen($moduleName) + 1; /* extra zero-byte */;
        $rawName    = Core::new("char[$nameLength]", false, static::targetPersistent());
        Core::memcpy($rawName, $moduleName, $nameLength - 1);
        $rawName[$nameLength - 1] = "\0";

        $module->size       = Core::sizeof($module);
        $module->type       = static::targetPersistent() ? self::MODULE_PERSISTENT : self::MODULE_TEMPORARY;
        $module->name       = $rawName;
        $module->zend_api   = static::targetApiVersion();
        $module->zend_debug = (int)static::targetDebug();
        $module->zts        = (int)static::targetThreadSafe();

        $globalType = static::globalType();
        if ($globalType !== null) {
            $module->globals_size = Core::sizeof(Core::type($globalType));
            $memoryStructure      = Core::new($globalType, false, static::targetPersistent());
            $module->globals_ptr  = Core::addr($memoryStructure);
        }

        // Since PHP 8.4 the module type is passed explicitly instead of being read from the entry
        $realModulePointer = PHP_VERSION_ID >= 80400
            ? Core::call('zend_register_module_ex', Core::addr($module), $module->type)
            : Core::call('zend_register_module_ex', Core::addr($module));
        if ($realModulePointer === null) {
            throw new \RuntimeException('Can not register module ' . $this->moduleName);
        }

        $this->moduleEntry = $realModulePointer;

        if (static::targetPersistent()) {
            $this->makeRegistryKeyPersistent();
        }

        (new \ReflectionMethod(\ReflectionExtension::class, '__construct'))->invoke($this, $moduleName);
    }

    /**
     * Swaps the module_registry bucket key for a persistent, permanent interned string
     *
     * At runtime zend_register_module_ex() interns the registry key into the request's interned string table,
     * which frees it at request end: the key of a persistent module would dangle from then on, and the
     * registry teardown at process shutdown reads it.
     */
    private function makeRegistryKeyPersistent(): void
    {
        $lowerName = strtolower($this->moduleName);
        $registry  = Core::$modules->getRawValue();
        $numUsed   = $registry->nNumUsed;
        for ($index = 0; $index < $numUsed; $index++) {
            $bucket = $registry->arData[$index];
            if ($bucket->key === null || StringEntry::fromCData($bucket->key)->getStringValue() !== $lowerName) {
                continue;
            }
            if ($bucket->key->gc->u->type_info & self::IS_STR_PERMANENT) {
                return;
            }
            $length    = strlen($lowerName);
            $valOffset = Core::type('zend_string')->getStructFieldOffset('val');
            $buffer    = Core::new('char[' . ($valOffset + $length + 1) . ']', false, true);
            Core::memcpy($buffer + $valOffset, $lowerName, $length);

            $key = Core::cast('zend_string *', Core::addr($buffer));
            $key->gc->refcount     = 1;
            $key->gc->u->type_info = ReflectionValue::IS_STRING
                | ReferenceCountedInterface::GC_NOT_COLLECTABLE
                | ReferenceCountedInterface::GC_IMMUTABLE  // IS_STR_INTERNED
                | ReferenceCountedInterface::GC_PERSISTENT // IS_STR_PERSISTENT
                | self::IS_STR_PERMANENT;
            $key->h   = $bucket->h;
            $key->len = $length;

            $bucket->key = $key;

            return;
        }
    }

    /**
     * Starts this module
     *
     * Startup includes calling callbacks for global memory allocation, checking deps, etc
     */
    final public function startup(): void
    {
        if ($this instanceof ControlModuleGlobalsInterface) {
            $closure = (new \ReflectionMethod($this, '__globalConstruct'))->getClosure();
            $hook    = new ExtensionConstructorHook($closure, $this->moduleEntry);
            $hook->install();
        }

        $result = Core::call('zend_startup_module_ex', $this->moduleEntry);
        if ($result !== Core::SUCCESS) {
            throw new \RuntimeException('Can not startup module ' . $this->moduleName);
        }
    }

    /**
     * This getter extends general logic with automatic casting global memory to required type
     *
     * @inheritDoc
     */
    final public function getGlobals(): ?CData
    {
        $rawPointer = parent::getGlobals();
        if ($rawPointer !== null) {
            $rawPointer = Core::cast(static::globalType(), $rawPointer);
        }

        return $rawPointer;
    }

    /**
     * Detects a module name by class name
     */
    private static function detectModuleName(): string
    {
        $classNameParts = explode('\\', static::class);
        $className      = end($classNameParts);
        $prefixName     = strstr($className, 'Module', true);
        if ($prefixName !== false) {
            $className = $prefixName;
        }
        // Converts camelCase to snake_case; preg_replace_callback() returns null on a PCRE error,
        // and strtolower(null) is deprecated since PHP 8.1, so the unsplit class name is used then
        $snakeCased = preg_replace_callback('/([a-z])([A-Z])/', function ($match) {
            return $match[1] . '_' . $match[2];
        }, $className);
        $moduleName = strtolower($snakeCased ?? $className);

        return $moduleName;
    }
}
