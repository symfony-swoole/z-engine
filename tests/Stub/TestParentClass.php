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

class TestParentClass
{
    public const PARENT_CONST = 'parent-const';

    public static array $constructed = [];

    public function __construct()
    {
        self::$constructed[] = static::class;
    }

    public function __toString(): string
    {
        return 'parent';
    }
}
