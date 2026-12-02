<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\DateTime;

use Symfony\Component\HttpFoundation\RequestStack;

final readonly class DefaultDateTimeFormatter implements DateTimeFormatterInterface, DatePartFormatterInterface
{
    private const string DATE_FALLBACK_FORMAT = 'Y-m-d';

    private const string TIME_FALLBACK_FORMAT = 'H:i';

    public function __construct(
        private ?RequestStack $requestStack = null,
        private ?string $timezone = null,
        private string $fallbackFormat = 'Y-m-d H:i',
    ) {
    }

    public function format(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface && null !== $this->timezone && '' !== $this->timezone) {
            $value = \DateTimeImmutable::createFromInterface($value)->setTimezone(new \DateTimeZone($this->timezone));
        }

        return $this->localize($value, withDate: true, withTime: true, fallbackFormat: $this->fallbackFormat);
    }

    public function formatDate(mixed $value): string
    {
        return $this->localize($value, withDate: true, withTime: false, fallbackFormat: self::DATE_FALLBACK_FORMAT);
    }

    public function formatTime(mixed $value): string
    {
        return $this->localize($value, withDate: false, withTime: true, fallbackFormat: self::TIME_FALLBACK_FORMAT);
    }

    private function localize(mixed $value, bool $withDate, bool $withTime, string $fallbackFormat): string
    {
        if (!$value instanceof \DateTimeInterface) {
            return is_scalar($value) ? (string) $value : '';
        }

        if (!class_exists(\IntlDateFormatter::class)) {
            return $value->format($fallbackFormat);
        }

        // The timezone object, since Intl knows no timezone by the name of an offset, such as "+01:00".
        $formatter = new \IntlDateFormatter(
            $this->getLocale(),
            $withDate ? \IntlDateFormatter::MEDIUM : \IntlDateFormatter::NONE,
            $withTime ? \IntlDateFormatter::SHORT : \IntlDateFormatter::NONE,
            $value->getTimezone(),
        );
        $formatted = $formatter->format($value);

        return false === $formatted ? $value->format($fallbackFormat) : $formatted;
    }

    private function getLocale(): string
    {
        return $this->requestStack?->getCurrentRequest()?->getLocale() ?? 'en';
    }
}
