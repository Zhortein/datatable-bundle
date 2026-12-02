<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Tests\Unit\DateTime;

use PHPUnit\Framework\TestCase;
use Zhortein\DatatableBundle\DateTime\DefaultDateTimeFormatter;

final class DefaultDateTimeFormatterTest extends TestCase
{
    public function test_it_formats_datetime_with_fallback_format_when_intl_is_unavailable_or_as_fallback(): void
    {
        $formatter = new DefaultDateTimeFormatter(
            fallbackFormat: 'Y-m-d H:i',
        );

        $formatted = $formatter->format(new \DateTimeImmutable('2026-05-09 14:30:00'));

        self::assertNotSame('', $formatted);
    }

    public function test_it_formats_a_date_alone_on_its_own_day_whatever_the_configured_timezone(): void
    {
        $formatter = new DefaultDateTimeFormatter(timezone: 'America/Los_Angeles');

        $formatted = $formatter->formatDate(new \DateTimeImmutable('2026-05-09 00:00:00', new \DateTimeZone('UTC')));

        self::assertMatchesRegularExpression('/(^|\D)0?9(\D|$)/', $formatted);
        self::assertStringNotContainsString(':', $formatted);
    }

    public function test_it_formats_a_time_alone(): void
    {
        $formatter = new DefaultDateTimeFormatter(timezone: 'America/Los_Angeles');

        $formatted = $formatter->formatTime(new \DateTimeImmutable('1970-01-01 14:30:00', new \DateTimeZone('UTC')));

        self::assertMatchesRegularExpression('/14:30|2:30/', $formatted);
        self::assertStringNotContainsString('1970', $formatted);
    }

    public function test_it_formats_a_value_whose_timezone_is_an_offset(): void
    {
        // PostgreSQL returns a timestamptz aggregate with an offset, which Intl knows by no timezone name.
        $value = new \DateTimeImmutable('2024-01-01 10:00:00+01:00');
        $formatter = new DefaultDateTimeFormatter();

        self::assertMatchesRegularExpression('/10:00|10 AM/', $formatter->format($value));
        self::assertMatchesRegularExpression('/(^|\D)0?1(\D|$)/', $formatter->formatDate($value));
    }

    public function test_it_returns_scalar_values_as_strings(): void
    {
        $formatter = new DefaultDateTimeFormatter();

        self::assertSame('raw value', $formatter->format('raw value'));
        self::assertSame('123', $formatter->format(123));
    }

    public function test_it_returns_empty_string_for_non_datetime_non_scalar_values(): void
    {
        $formatter = new DefaultDateTimeFormatter();

        self::assertSame('', $formatter->format(['invalid']));
        self::assertSame('', $formatter->format(new \stdClass()));
    }
}
