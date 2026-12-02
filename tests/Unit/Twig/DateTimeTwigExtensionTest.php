<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Tests\Unit\Twig;

use PHPUnit\Framework\TestCase;
use Twig\Attribute\AsTwigFunction;
use Zhortein\DatatableBundle\DateTime\DateTimeFormatterInterface;
use Zhortein\DatatableBundle\DateTime\DefaultDateTimeFormatter;
use Zhortein\DatatableBundle\Twig\DateTimeTwigExtension;

final class DateTimeTwigExtensionTest extends TestCase
{
    public function test_format_method_is_exposed_as_twig_function(): void
    {
        $reflectionMethod = new \ReflectionMethod(DateTimeTwigExtension::class, 'formatDateTime');
        $attributes = $reflectionMethod->getAttributes(AsTwigFunction::class);

        self::assertCount(1, $attributes);

        $attribute = $attributes[0]->newInstance();

        self::assertSame('zhortein_datatable_datetime', $attribute->name);
    }

    public function test_it_formats_datetime_values(): void
    {
        $extension = new DateTimeTwigExtension(new DefaultDateTimeFormatter(
            fallbackFormat: 'Y-m-d H:i',
        ));

        $formatted = $extension->formatDateTime(new \DateTimeImmutable('2026-05-09 14:30:00'));

        self::assertNotSame('', $formatted);
    }

    public function test_a_formatter_that_cannot_format_a_date_alone_formats_it_whole(): void
    {
        $extension = new DateTimeTwigExtension(new class implements DateTimeFormatterInterface {
            public function format(mixed $value): string
            {
                return 'whole';
            }
        });

        self::assertSame('whole', $extension->formatDate(new \DateTimeImmutable('2026-05-09')));
        self::assertSame('whole', $extension->formatTime(new \DateTimeImmutable('14:30')));
    }
}
