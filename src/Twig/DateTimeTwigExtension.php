<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Twig;

use Twig\Attribute\AsTwigFunction;
use Zhortein\DatatableBundle\DateTime\DatePartFormatterInterface;
use Zhortein\DatatableBundle\DateTime\DateTimeFormatterInterface;

final readonly class DateTimeTwigExtension
{
    public function __construct(
        private DateTimeFormatterInterface $dateTimeFormatter,
    ) {
    }

    #[AsTwigFunction('zhortein_datatable_datetime')]
    public function formatDateTime(mixed $value): string
    {
        return $this->dateTimeFormatter->format($value);
    }

    /**
     * Formats a date alone, or whole with a formatter that cannot.
     */
    #[AsTwigFunction('zhortein_datatable_date')]
    public function formatDate(mixed $value): string
    {
        if (!$this->dateTimeFormatter instanceof DatePartFormatterInterface) {
            return $this->dateTimeFormatter->format($value);
        }

        return $this->dateTimeFormatter->formatDate($value);
    }

    /**
     * Formats a time alone, or with its date with a formatter that cannot.
     */
    #[AsTwigFunction('zhortein_datatable_time')]
    public function formatTime(mixed $value): string
    {
        if (!$this->dateTimeFormatter instanceof DatePartFormatterInterface) {
            return $this->dateTimeFormatter->format($value);
        }

        return $this->dateTimeFormatter->formatTime($value);
    }
}
