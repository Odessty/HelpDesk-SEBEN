<?php

declare(strict_types=1);

final class SlaCalculator
{
    private const HOURS_BY_PRIORITY = [
        'Critica' => 2,
        'Alta' => 4,
        'Media' => 12,
        'Baja' => 24,
    ];

    public static function hoursForPriority(string $priority): int
    {
        if (!isset(self::HOURS_BY_PRIORITY[$priority])) {
            throw new InvalidArgumentException('La prioridad del ticket no es valida.');
        }

        return self::HOURS_BY_PRIORITY[$priority];
    }

    public static function deadline(DateTimeImmutable $createdAt, string $priority): DateTimeImmutable
    {
        return $createdAt->modify(sprintf('+%d hours', self::hoursForPriority($priority)));
    }

    public static function isWithinDeadline(
        DateTimeImmutable $createdAt,
        DateTimeImmutable $resolvedAt,
        string $priority
    ): bool {
        return $resolvedAt <= self::deadline($createdAt, $priority);
    }
}