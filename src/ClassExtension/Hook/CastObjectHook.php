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

namespace ZEngine\ClassExtension\Hook;

use FFI\CData;
use ZEngine\Core;
use ZEngine\Hook\AbstractHook;
use ZEngine\Reflection\ReflectionValue;
use ZEngine\Type\ObjectEntry;

/**
 * Receiving hook for casting object to another type
 */
class CastObjectHook extends AbstractHook
{
    protected const HOOK_FIELD = 'cast_object';

    /**
     * Object instance to perform casting
     */
    protected CData $object;

    /**
     * Holds a return value
     */
    protected CData $returnValue;

    /**
     * Cast type
     */
    protected int $type;

    /**
     * Status of the last proceed() within the current handle() call, null if there was none
     *
     * The engine hands cast_object an uninitialized retval slot that only a successful original
     * handler writes, so the status decides whether getResult() may read it.
     */
    private ?int $lastProceedStatus = null;

    /**
     * typedef int (*zend_object_cast_t)(zend_object *readobj, zval *retval, int type);
     *
     * @inheritDoc
     */
    public function handle(...$rawArguments): int
    {
        [$this->object, $this->returnValue, $this->type] = $rawArguments;
        $this->lastProceedStatus = null;

        $result = ($this->userHandler)($this);
        if ($result === null && $this->lastProceedStatus === Core::FAILURE) {
            // The user handler fell through to an original handler that could not cast: report the
            // failure, so the engine applies its default (a warning and 1 for numeric casts, an Error
            // for string casts) instead of taking NULL as a value of the requested type
            return Core::FAILURE;
        }
        ReflectionValue::fromValueEntry($this->returnValue)->setNativeValue($result);

        return Core::SUCCESS;
    }

    /**
     * Returns the cast type
     *
     * @see ReflectionValue class constants, like ReflectionValue::IS_DOUBLE
     */
    public function getCastType(): int
    {
        return $this->type;
    }

    /**
     * Returns an object instance
     */
    public function getObject(): object
    {
        $objectInstance = ObjectEntry::fromCData($this->object)->getNativeValue();

        return $objectInstance;
    }

    /**
     * Returns result of casting from a successful call to proceed(), null otherwise
     *
     * The retval slot is written only by a successful proceed(): before one, or after a failed
     * one, it is uninitialized memory.
     */
    public function getResult()
    {
        if ($this->lastProceedStatus !== Core::SUCCESS) {
            return null;
        }
        ReflectionValue::fromValueEntry($this->returnValue)->getNativeValue($result);

        return $result;
    }

    /**
     * Proceeds with object casting
     */
    public function proceed()
    {
        if (!$this->hasOriginalHandler()) {
            throw new \LogicException('Original handler is not available');
        }
        $this->lastProceedStatus = ($this->originalHandler)($this->object, $this->returnValue, $this->type);

        return $this->lastProceedStatus;
    }
}
