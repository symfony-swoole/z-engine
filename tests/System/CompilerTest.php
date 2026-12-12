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

namespace ZEngine\System;

use PHPUnit\Framework\TestCase;
use ZEngine\AbstractSyntaxTree\DeclarationNode;
use ZEngine\AbstractSyntaxTree\NodeKind;
use ZEngine\Core;

class CompilerTest extends TestCase
{
    public function testParseString(): void
    {
        $source = '/** Doc */ function ' . str_repeat('f', 3) . '() { return 1 + 2; }';
        $root   = Core::$compiler->parseString($source, 'parsed.php');

        $this->assertSame(NodeKind::AST_STMT_LIST, $root->getKind());
        $function = $root->getChild(0);
        $this->assertInstanceOf(DeclarationNode::class, $function);
        $this->assertSame('fff', $function->getName());
        $this->assertSame('/** Doc */', $function->getDocComment());

        $function->setName('g' . str_repeat('g', 2));
        unset($root);
        // The tree stays alive as long as one of its nodes does
        $this->assertSame('ggg', $function->getName());
    }

    public function testParseStringThrowsParseError(): void
    {
        $this->expectException(\ParseError::class);
        Core::$compiler->parseString('return (;');
    }

    public function testParseStringDoesNotLeak(): void
    {
        $source = 'class Foo { public function bar() { return "x" . $y; } }';
        for ($i = 0; $i < 20; $i++) {
            Core::$compiler->parseString($source . '');
        }
        $before = memory_get_usage();
        for ($i = 0; $i < 200; $i++) {
            Core::$compiler->parseString($source . '');
        }
        $this->assertLessThan(1024, memory_get_usage() - $before);
    }
}
