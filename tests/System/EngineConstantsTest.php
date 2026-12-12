<?php
/**
 * Z-Engine framework
 *
 * This source file is subject to the license that is bundled
 * with this source code in the file LICENSE.
 *
 */
declare(strict_types=1);

namespace ZEngine\System;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionClassConstant;
use ZEngine\AbstractSyntaxTree\NodeKind;
use ZEngine\Core;
use ZEngine\Reflection\ReflectionValue;
use ZEngine\Type\ReferenceCountedInterface;

/**
 * Compares the engine constants z-engine declares by hand with the running PHP's own headers
 *
 * Flags, types, opcodes and AST kinds have no runtime export, and the engine renumbers some of them between versions:
 * PHP 8.5 moved ZEND_ACC_USE_GUARDS and inserted AST_OP_ARRAY, for example. A stale value reads the wrong bit or
 * node without any error, so every value is checked against the headers of the PHP running the tests. The test needs
 * those headers (the official php Docker images have them) and is skipped without them.
 */
class EngineConstantsTest extends TestCase
{
    /**
     * Constants with no #define in the headers, by their header name
     */
    private const NOT_DEFINES = [
        'SUCCESS'      => 0,  // enum ZEND_RESULT_CODE
        'FAILURE'      => -1, // enum ZEND_RESULT_CODE
        'MM_ALIGNMENT' => 8,  // ZEND_MM_ALIGNMENT, which zend_alloc.h derives from the platform
    ];

    private static ?array $defines = null;

    private static ?array $astKinds = null;

    public static function declaringClasses(): array
    {
        return [
            'Core'                      => [Core::class, ''],
            'ReflectionValue'           => [ReflectionValue::class, ''],
            'ReferenceCountedInterface' => [ReferenceCountedInterface::class, ''],
            'OpCode'                    => [OpCode::class, 'ZEND_'],
        ];
    }

    #[DataProvider('declaringClasses')]
    public function testDefinesMatchTheHeaders(string $className, string $headerPrefix): void
    {
        $defines    = self::defines();
        $mismatches = [];
        foreach (self::publicConstants($className) as $name => $value) {
            $headerName = $headerPrefix . $name;
            $expected   = $defines[$headerName] ?? self::NOT_DEFINES[$name] ?? null;
            if ($expected === null) {
                // Something the running version does not have, an opcode for example, is declared as -1
                if ($value !== -1) {
                    $mismatches[] = "$name = $value: the headers have no $headerName";
                }
            } elseif ($expected !== $value) {
                $mismatches[] = "$name = $value, but $headerName = $expected";
            }
        }

        $this->assertSame([], $mismatches);
    }

    public function testEveryOpcodeHasAConstant(): void
    {
        $defines = self::defines();
        $ours    = array_values((new ReflectionClass(OpCode::class))->getConstants());
        $missing = [];
        for ($opcode = 0; $opcode <= $defines['ZEND_VM_LAST_OPCODE']; $opcode++) {
            $name = array_search($opcode, self::$opcodeDefines, true);
            if ($name !== false && !in_array($opcode, $ours, true)) {
                $missing[] = "$name = $opcode";
            }
        }

        $this->assertSame([], $missing);
    }

    public function testAstKindsMatchTheHeaders(): void
    {
        $kinds      = self::astKinds();
        $ours       = self::publicConstants(NodeKind::class);
        $mismatches = [];
        foreach ($ours as $name => $value) {
            if (!isset($kinds[$name])) {
                // A kind the running version does not have is declared as -1
                if ($value !== -1) {
                    $mismatches[] = "$name = $value: the headers have no ZEND_$name";
                }
            } elseif ($kinds[$name] !== $value) {
                $mismatches[] = "$name = $value, but ZEND_$name = {$kinds[$name]}";
            }
        }
        foreach (array_diff_key($kinds, $ours) as $name => $value) {
            $mismatches[] = "NodeKind has no $name = $value";
        }

        $this->assertSame([], $mismatches);
    }

    /**
     * Public constants of the class and the interfaces it implements, but those marked as deprecated
     *
     * @return array<string, int>
     */
    private static function publicConstants(string $className): array
    {
        $constants = [];
        foreach ((new ReflectionClass($className))->getReflectionConstants(ReflectionClassConstant::IS_PUBLIC) as $constant) {
            if (str_contains((string) $constant->getDocComment(), '@deprecated')) {
                continue;
            }
            $constants[$constant->getName()] = $constant->getValue();
        }

        return $constants;
    }

    /**
     * Opcode names by their define, for testEveryOpcodeHasAConstant()
     *
     * @var array<string, int>
     */
    private static array $opcodeDefines = [];

    private static function defines(): array
    {
        if (self::$defines !== null) {
            return self::$defines;
        }
        $zend    = self::zendIncludeDirectory();
        $defines = [];
        foreach (['zend_types.h', 'zend_compile.h', 'zend_execute.h', 'zend_vm_opcodes.h'] as $header) {
            $parsed = self::parseDefines(file_get_contents($zend . $header), $defines);
            if ($header === 'zend_vm_opcodes.h') {
                foreach (array_diff_key($parsed, $defines) as $name => $value) {
                    if (!str_starts_with($name, 'ZEND_VM_')) {
                        self::$opcodeDefines[$name] = $value;
                    }
                }
            }
            $defines = $parsed;
        }

        return self::$defines = $defines;
    }

    /**
     * AST kinds by name (without the ZEND_ prefix), in the order of zend_ast.h's enum
     *
     * @return array<string, int>
     */
    private static function astKinds(): array
    {
        if (self::$astKinds !== null) {
            return self::$astKinds;
        }
        $source = file_get_contents(self::zendIncludeDirectory() . 'zend_ast.h');
        self::assertSame(1, preg_match('/enum _zend_ast_kind \{(.*?)\};/s', $source, $enum));

        $known = self::parseDefines($source, []);
        $kinds = [];
        $next  = 0;
        foreach (explode("\n", self::withoutComments($enum[1])) as $line) {
            if (!preg_match('/^\s*(ZEND_(AST_\w+))\s*(?:=\s*([^,]+))?,?\s*$/', $line, $match)) {
                continue;
            }
            $value = isset($match[3]) ? self::evaluate($match[3], $known) : $next;
            self::assertNotNull($value, "Cannot evaluate $match[1]");
            $known[$match[1]] = $value;
            $kinds[$match[2]] = $value;
            $next             = $value + 1;
        }

        return self::$astKinds = $kinds;
    }

    /**
     * Adds the #defines of the source whose values are integer expressions to the known ones
     */
    private static function parseDefines(string $source, array $known): array
    {
        foreach (explode("\n", self::withoutComments($source)) as $line) {
            if (preg_match('/^\s*#\s*define\s+(\w+)\s+(.+)$/', $line, $match)) {
                $value = self::evaluate($match[2], $known);
                if ($value !== null) {
                    $known[$match[1]] = $value;
                }
            }
        }

        return $known;
    }

    /**
     * Evaluates an integer constant expression of numbers, known names, shifts, |, + and parentheses
     */
    private static function evaluate(string $expression, array $known): ?int
    {
        $expression = trim(str_replace(['1u', '1U'], '1', $expression));
        $expression = preg_replace_callback('/\b0[xX]([0-9a-fA-F]+)\b/', fn (array $hex) => (string) hexdec($hex[1]), $expression);
        $unknown    = false;
        $expression = preg_replace_callback('/\b[A-Za-z_]\w*\b/', function (array $name) use ($known, &$unknown) {
            if (!isset($known[$name[0]])) {
                $unknown = true;
            }

            return '(' . ($known[$name[0]] ?? 0) . ')';
        }, $expression);
        if ($unknown || $expression === '' || !preg_match('/^[\s\d()<>|+\-]+$/', $expression)) {
            return null;
        }

        // Only digits, parentheses, shifts, | and + reach this point
        return eval('return ' . $expression . ';');
    }

    private static function withoutComments(string $source): string
    {
        return preg_replace(['~/\*.*?\*/~s', '~//[^\n]*~'], '', $source);
    }

    private static function zendIncludeDirectory(): string
    {
        $includeDirectory = trim((string) @shell_exec('php-config --include-dir 2>/dev/null')) ?: '/usr/local/include/php';
        $zend             = $includeDirectory . '/Zend/';
        if (!is_file($zend . 'zend_compile.h')) {
            self::markTestSkipped('The PHP headers are not installed, nothing to compare the constants with');
        }

        return $zend;
    }
}
