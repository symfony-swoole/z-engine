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

use FFI\CData;
use ZEngine\Core;

/**
 * Owns the memory behind a tree made by Compiler::parseString(): the nodes live in a z-engine arena and hold
 * refcounted payloads. Every Node wrapper of the tree keeps this alive; the payloads (zend_ast_destroy) and
 * the arena buffer are released once, when the last wrapper goes or on release().
 *
 * Further arena blocks the engine chains for very large sources are its own and are freed at request end.
 */
final class AstOwnership
{
    public function __construct(private ?CData $rootAst, private ?CData $arenaBuffer)
    {
    }

    public function release(): void
    {
        if ($this->rootAst !== null) {
            Core::call('zend_ast_destroy', Core::cast('zend_ast *', $this->rootAst));
            $this->rootAst = null;
        }
        if ($this->arenaBuffer !== null) {
            Core::free($this->arenaBuffer);
            $this->arenaBuffer = null;
        }
    }

    public function __destruct()
    {
        $this->release();
    }
}
