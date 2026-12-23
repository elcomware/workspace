<?php

namespace App\Logging;

use DateTimeInterface;
use Error;
use Illuminate\Database\QueryException;
use Monolog\Formatter\FormatterInterface;
use Monolog\LogRecord;
use Throwable;

final class OperationsLogFormatter implements FormatterInterface
{
    public function format(LogRecord $record): string
    {
        $exception = $record->context['exception'] ?? null;

        return json_encode([
            'time' => $record->datetime->format(DateTimeInterface::ATOM),
            'level' => $record->level->getName(),
            'category' => match (true) {
                $exception instanceof QueryException => 'database_exception',
                $exception instanceof Error => 'runtime_error',
                $exception instanceof Throwable => 'application_exception',
                default => 'application_event',
            },
        ], JSON_THROW_ON_ERROR)."\n";
    }

    /** @param array<LogRecord> $records */
    public function formatBatch(array $records): string
    {
        return implode('', array_map($this->format(...), $records));
    }
}
