<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Enum;

enum CellType: string
{
    case Array = 'array';
    case Boolean = 'boolean';
    case Date = 'date';
    case Datetime = 'datetime';
    case Default = 'default';
    case Enum = 'enum';
    case Numeric = 'numeric';
    case String = 'string';
    case Time = 'time';

    public static function fromNullableString(?string $type): self
    {
        if (null === $type || '' === trim($type)) {
            return self::Default;
        }

        return self::tryFrom(strtolower(trim($type))) ?? self::Default;
    }

    /**
     * The type a theme presents the cell as, a theme knowing a date or a time alone as a datetime.
     */
    public function presentedAs(): self
    {
        return match ($this) {
            self::Date, self::Time => self::Datetime,
            default => $this,
        };
    }

    public function getTemplateName(): string
    {
        return $this->presentedAs()->value;
    }
}
