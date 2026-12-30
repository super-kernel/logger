<?php

declare(strict_types=1);

namespace SuperKernel\Logger\Formatter;

use Monolog\Formatter\LineFormatter;
use Monolog\Level;
use Monolog\LogRecord;
use SuperKernel\Logger\Constants\RecordExtraName;

use function explode;
use function implode;
use function is_array;
use function is_string;
use function ord;
use function preg_match;
use function preg_replace_callback;
use function rtrim;
use function sprintf;

/**
 * Formats a record as `<timestamp> [<LEVEL>] <message>`, followed on the first line by its diagnostic fields as
 * `name=value` pairs, with ANSI colors when decorated.
 *
 * It renders neither PSR-3 context nor other extra data.
 */
final class ConsoleFormatter extends LineFormatter
{
    private const string ANSI_RESET = "\033[0m";

    private const string ANSI_FAINT = "\033[2m";

    private const string ANSI_RED = "\033[31m";

    private const string ANSI_GREEN = "\033[32m";

    private const string ANSI_YELLOW = "\033[33m";

    private const string ANSI_CYAN = "\033[36m";

    private const string LINE_FORMAT = '%extra.super_kernel_timestamp% %extra.super_kernel_level% %message%' . "\n";

    private const string DATE_FORMAT = 'Y-m-d\\TH:i:s.vP';

    /** A character that a diagnostic field value must be quoted for, and that a field name must not contain */
    private const string QUOTED_CHARACTER = '/[\s"=\\\\\x00-\x1f\x7f]/';

    public function __construct(private readonly bool $decorated = false)
    {
        parent::__construct(
            format: self::LINE_FORMAT,
            dateFormat: self::DATE_FORMAT,
            allowInlineLineBreaks: true,
            ignoreEmptyContextAndExtra: true,
            includeStacktraces: true,
        );
    }

    public function format(LogRecord $record): string
    {
        $timestamp = $record->datetime->format(self::DATE_FORMAT);
        $level = '[' . $record->level->getName() . ']';
        $levelColor = match ($record->level) {
            Level::Emergency,
            Level::Alert,
            Level::Critical,
            Level::Error   => self::ANSI_RED,
            Level::Warning => self::ANSI_YELLOW,
            Level::Notice  => self::ANSI_CYAN,
            Level::Info,
            Level::Debug => self::ANSI_GREEN,
        };

        $fields = $this->fields($record->extra[RecordExtraName::DiagnosticContext->value] ?? null);

        if ($this->decorated) {
            $timestamp = self::ANSI_FAINT . $timestamp . self::ANSI_RESET;
            $level = $levelColor . $level . self::ANSI_RESET;
            $fields = '' === $fields ? '' : self::ANSI_FAINT . $fields . self::ANSI_RESET;
        }

        $message = $record->message;

        if ('' !== $fields) {
            // The fields follow the first line, so that they stay next to the message above a stack trace.
            $lines = explode("\n", $message, 2);
            $lines[0] = '' === $lines[0] ? $fields : $lines[0] . ' ' . $fields;
            $message = implode("\n", $lines);
        }

        $record = $record->with(message: $message, extra: [
            ...$record->extra,
            'super_kernel_timestamp' => $timestamp,
            'super_kernel_level'     => $level,
        ]);

        return rtrim(parent::format($record)) . "\n";
    }

    /**
     * Renders diagnostic fields as space-separated name=value pairs. A value that is empty or contains whitespace, a
     * quote, an equals sign, a backslash, or a control character is quoted with those characters escaped; an entry
     * whose name or value is not a string, or whose name needs quoting, is left out.
     */
    private function fields(mixed $fields): string
    {
        if (!is_array($fields)) {
            return '';
        }

        $pairs = [];

        foreach ($fields as $name => $value) {
            if (!is_string($name) || !is_string($value) || '' === $name
                || 1 === preg_match(self::QUOTED_CHARACTER, $name)
            ) {
                continue;
            }

            if ('' === $value || 1 === preg_match(self::QUOTED_CHARACTER, $value)) {
                $value = '"' . preg_replace_callback(
                    '/[\\\\"\x00-\x1f\x7f]/',
                    static fn(array $match): string => match ($match[0]) {
                        '\\'    => '\\\\',
                        '"'     => '\\"',
                        "\n"    => '\\n',
                        "\r"    => '\\r',
                        "\t"    => '\\t',
                        default => sprintf('\\x%02X', ord($match[0])),
                    },
                    $value,
                ) . '"';
            }

            $pairs[] = $name . '=' . $value;
        }

        return implode(' ', $pairs);
    }

    public function isDecorated(): bool
    {
        return $this->decorated;
    }
}
