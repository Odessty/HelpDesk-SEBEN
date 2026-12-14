<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/utils/SlaCalculator.php';

function expectSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(sprintf('%s: esperado %s, recibido %s', $message, var_export($expected, true), var_export($actual, true)));
    }
}

$createdAt = new DateTimeImmutable('2026-12-13T10:00:00+00:00');
$expectedHours = ['Critica' => 2, 'Alta' => 4, 'Media' => 12, 'Baja' => 24];

foreach ($expectedHours as $priority => $hours) {
    expectSame($hours, SlaCalculator::hoursForPriority($priority), sprintf('SLA para prioridad %s', $priority));
    expectSame(
        $createdAt->modify(sprintf('+%d hours', $hours))->getTimestamp(),
        SlaCalculator::deadline($createdAt, $priority)->getTimestamp(),
        sprintf('Fecha limite para prioridad %s', $priority)
    );
}

expectSame(
    true,
    SlaCalculator::isWithinDeadline($createdAt, $createdAt->modify('+2 hours'), 'Critica'),
    'Una resolucion exactamente en el limite cumple el SLA'
);
expectSame(
    false,
    SlaCalculator::isWithinDeadline($createdAt, $createdAt->modify('+2 hours 1 second'), 'Critica'),
    'Una resolucion posterior al limite incumple el SLA'
);

try {
    SlaCalculator::hoursForPriority('Urgente');
    throw new RuntimeException('Una prioridad desconocida debe rechazarse.');
} catch (InvalidArgumentException) {
}

fwrite(STDOUT, "Pruebas de SLA correctas.\n");
