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

use ZEngine\ClassExtension\Hook\GetPropertiesForHook;
use ZEngine\ClassExtension\Hook\HasPropertyHook;
use ZEngine\ClassExtension\Hook\UnsetPropertyHook;
use ZEngine\ClassExtension\ObjectCreateInterface;
use ZEngine\ClassExtension\ObjectCreateTrait;
use ZEngine\ClassExtension\ObjectGetPropertiesForInterface;
use ZEngine\ClassExtension\ObjectHasPropertyInterface;
use ZEngine\ClassExtension\ObjectUnsetPropertyInterface;

/**
 * Declares the has_property, unset_property and get_properties_for handlers through the interfaces only
 */
class TestPropertyHandlers implements
    ObjectCreateInterface,
    ObjectGetPropertiesForInterface,
    ObjectHasPropertyInterface,
    ObjectUnsetPropertyInterface
{
    use ObjectCreateTrait;

    public static array $log = [];

    public ?int $property = 42;

    public ?int $absent = null;

    public static function __fieldIsset(HasPropertyHook $hook): int
    {
        self::$log[] = 'isset:' . $hook->getMemberName();

        // isset() of a null property is false by default: answering true shows the handler decides
        return $hook->getMemberName() === 'absent' ? 1 : $hook->proceed();
    }

    public static function __fieldUnset(UnsetPropertyHook $hook): void
    {
        // Not calling proceed() keeps the property: shows the handler decides
        self::$log[] = 'unset:' . $hook->getMemberName();
    }

    public static function __getFields(GetPropertiesForHook $hook): array
    {
        self::$log[] = 'fields:' . get_class($hook->getObject());

        return ['a' => 1, 'b' => true, 'c' => 42.0];
    }
}
