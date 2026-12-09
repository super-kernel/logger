<?php

declare(strict_types=1);

namespace SuperKernel\Logger\Processor;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use SuperKernel\Context\DiagnosticContext;
use SuperKernel\Logger\Constants\RecordExtraName;

/**
 * Adds the diagnostic fields of the current execution to a record's extra data when there are any.
 */
final readonly class DiagnosticContextProcessor implements ProcessorInterface
{
    public function __invoke(LogRecord $record): LogRecord
    {
        $fields = DiagnosticContext::all();

        if ([] === $fields) {
            return $record;
        }

        return $record->with(extra: [
            ...$record->extra,
            RecordExtraName::DiagnosticContext->value => $fields,
        ]);
    }
}
