<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Doctrine;

use Doctrine\DBAL\Types\BigIntType;
use Doctrine\DBAL\Types\GuidType;
use Doctrine\DBAL\Types\IntegerType;
use Doctrine\DBAL\Types\SmallIntType;
use Doctrine\DBAL\Types\StringType;
use Doctrine\DBAL\Types\TextType;
use Doctrine\DBAL\Types\Type;

/**
 * How the global search compares a field with its query, by the DBAL type the field's type is or extends.
 */
enum DoctrineSearchComparison
{
    case Text;
    case Integer;
    case BigInteger;
    case Uuid;

    private const string UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    /**
     * The comparison of a Doctrine type, or null when the global search cannot compare it.
     */
    public static function of(string $doctrineType): ?self
    {
        $type = Type::getType($doctrineType);

        return match (true) {
            // PostgreSQL has no LOWER() for its uuid columns, and GuidType extends StringType.
            $type instanceof GuidType => self::Uuid,
            $type instanceof StringType, $type instanceof TextType => self::Text,
            $type instanceof BigIntType => self::BigInteger,
            $type instanceof IntegerType, $type instanceof SmallIntType => self::Integer,
            default => null,
        };
    }

    public function condition(string $field, string $parameter): string
    {
        return sprintf(self::Text === $this ? 'LOWER(%s) LIKE :%s' : '%s = :%s', $field, $parameter);
    }

    /**
     * The value a field is compared with, or null when no field of this kind can match the query.
     */
    public function parameter(string $query): int|string|null
    {
        return match ($this) {
            self::Text => '%'.mb_strtolower($query).'%',
            self::Integer => is_numeric($query) ? (int) $query : null,
            self::BigInteger => is_numeric($query) ? $query : null,
            self::Uuid => 1 === preg_match(self::UUID_PATTERN, $query) ? mb_strtolower($query) : null,
        };
    }
}
