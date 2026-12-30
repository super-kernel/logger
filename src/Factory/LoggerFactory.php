<?php

declare(strict_types=1);

namespace SuperKernel\Logger\Factory;

use Monolog\Formatter\FormatterInterface;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Monolog\Processor\ProcessorInterface;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use SuperKernel\Logger\Processor\DiagnosticContextProcessor;

use function array_is_list;
use function get_debug_type;
use function sprintf;

/**
 * Creates Monolog loggers that write to one stream and carry the diagnostic fields of the current execution.
 */
final readonly class LoggerFactory
{
    /**
     * Creates a new logger with one stream handler; every call returns a new instance.
     *
     * @param list<ProcessorInterface> $processors Monolog processors that run, in order, after the diagnostic one,
     *                                             such as Monolog\Processor\PsrLogMessageProcessor
     *
     * @psalm-param LogLevel::* $minimumLevel
     *
     * @throws InvalidArgumentException When the minimum level is not a defined PSR-3 level, or the processors are not
     *                                  a list of Monolog processors
     */
    public function create(
        string              $channel,
        string              $stream,
        string              $minimumLevel = LogLevel::INFO,
        ?FormatterInterface $formatter = null,
        array               $processors = [],
    ): LoggerInterface
    {
        if (!array_is_list($processors)) {
            throw new InvalidArgumentException('The logger processors must be a list.');
        }

        foreach ($processors as $index => $processor) {
            if (!$processor instanceof ProcessorInterface) {
                throw new InvalidArgumentException(sprintf(
                    'The logger processor at index %d must implement %s; received %s.',
                    $index,
                    ProcessorInterface::class,
                    get_debug_type($processor),
                ));
            }
        }

        $handler = new StreamHandler($stream, $minimumLevel);

        if (null !== $formatter) {
            $handler->setFormatter($formatter);
        }

        return new Logger($channel, [
            $handler,
        ], [
            new DiagnosticContextProcessor(),
            ...$processors,
        ]);
    }
}
