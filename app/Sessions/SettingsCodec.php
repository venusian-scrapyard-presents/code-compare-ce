<?php

namespace App\Sessions;

use App\Folders\NameFilter;
use InvalidArgumentException;
use ReflectionMethod;
use ReflectionParameter;
use UnitEnum;

/**
 * Settings objects as arrays a database can hold, and back.
 *
 * An object is written by its public properties and read by its constructor's parameters of the same
 * names, so a setting that is added later is stored without a change here. Reading never fails: a
 * value that is missing or cannot be used becomes the default.
 */
class SettingsCodec
{
    /**
     * @return array<string, mixed>
     */
    public static function write(object $settings): array
    {
        return array_map(fn (mixed $value) => match (true) {
            $value instanceof UnitEnum => $value->name,
            $value instanceof NameFilter => (string) $value,
            is_object($value) => self::write($value),
            default => $value,
        }, get_object_vars($settings));
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $class  Every parameter of its constructor has one type and a default.
     * @return T
     */
    public static function read(string $class, mixed $stored): object
    {
        $values = [];

        foreach (new ReflectionMethod($class, '__construct')->getParameters() as $parameter) {
            $value = is_array($stored) ? self::value($parameter, $stored[$parameter->name] ?? null) : null;

            if (! is_null($value)) {
                $values[$parameter->name] = $value;
            }
        }

        try {
            return new $class(...$values);
        } catch (InvalidArgumentException) {
            return new $class;
        }
    }

    /**
     * A stored value as a parameter takes it, or null when it cannot be used.
     */
    private static function value(ReflectionParameter $parameter, mixed $value): mixed
    {
        $type = $parameter->getType()->getName();

        return match (true) {
            is_null($value) => null,
            $type === 'bool' => is_bool($value) ? $value : null,
            $type === 'int' => is_int($value) ? $value : null,
            enum_exists($type) => array_find($type::cases(), fn (UnitEnum $case) => $case->name === $value),
            $type === NameFilter::class => is_string($value) ? NameFilter::parse($value) : null,
            default => is_array($value) ? self::read($type, $value) : null,
        };
    }
}
