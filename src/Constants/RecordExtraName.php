<?php

declare(strict_types=1);

namespace SuperKernel\Logger\Constants;

/**
 * Names the extra data that SuperKernel adds to a log record, for formatters that render it.
 */
enum RecordExtraName: string
{
    /** The diagnostic fields of the execution that wrote the record, as an array of names to string values */
    case DiagnosticContext = 'diagnostic_context';
}
