<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\DateTime;

/**
 * Formats the date or the time of a value alone, as a column holding a date or a time shows it.
 *
 * Both read the value as it is, without changing its timezone, which could move a date to the day before.
 */
interface DatePartFormatterInterface
{
    public function formatDate(mixed $value): string;

    public function formatTime(mixed $value): string;
}
