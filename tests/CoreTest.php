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

namespace ZEngine;

use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use ZEngine\Type\ObjectEntry;

class CoreTest extends TestCase
{
    /**
     * A second Core::init() used to bind a new FFI instance and free the first one, together with
     * the type data of every CData created before it
     */
    #[RunInSeparateProcess]
    public function testRepeatedInitKeepsEarlierEntriesUsable(): void
    {
        $instance    = new \stdClass();
        $objectEntry = new ObjectEntry($instance);

        Core::init();

        $this->assertSame(spl_object_id($instance), $objectEntry->getHandle());
        $this->assertSame(\stdClass::class, $objectEntry->getClass()->getName());
    }
}
