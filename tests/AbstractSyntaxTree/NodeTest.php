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

namespace ZEngine\AbstractSyntaxTree;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ZEngine\Core;

class NodeTest extends TestCase
{
    public static function outOfRangeIndexProvider(): array
    {
        return [
            'negative'      => [-1],
            'past the last' => [2],
        ];
    }

    /**
     * A NEGATIVE index used to pass the `$index >= $totalChildren` guard and address the
     * memory in front of the child array (the node's own kind/attr/lineno header)
     */
    #[DataProvider('outOfRangeIndexProvider')]
    public function testChildAccessorsRejectOutOfRangeIndex(int $index): void
    {
        // A detached zend_ast header is enough: the guard must refuse before any child is read
        $rawNode       = Core::new('zend_ast');
        $rawNode->kind = NodeKind::AST_ASSIGN; // two children
        $node          = Node::fromCData(Core::addr($rawNode));

        foreach ([
            static fn() => $node->getChild($index),
            static fn() => $node->removeChild($index),
            static fn() => $node->replaceChild($index, $node),
        ] as $accessor) {
            try {
                $accessor();
                $this->fail('Child index ' . $index . ' must be rejected');
            } catch (\OutOfBoundsException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
