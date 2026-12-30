<?php

declare(strict_types=1);

namespace SuperKernel\Logger\Tests\Unit;

use Monolog\Formatter\FormatterInterface;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use Monolog\Processor\PsrLogMessageProcessor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use ReflectionClass;
use stdClass;
use SuperKernel\Context\DiagnosticContext;
use SuperKernel\Logger\Factory\LoggerFactory;
use SuperKernel\Logger\Formatter\ConsoleFormatter;
use SuperKernel\Logger\Processor\DiagnosticContextProcessor;
use Throwable;

use function file_get_contents;
use function is_file;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

use const PHP_EOL;

final class LoggerFactoryTest extends TestCase
{
    private ?string $logPath = null;

    protected function tearDown(): void
    {
        if (null !== $this->logPath && is_file($this->logPath)) {
            unlink($this->logPath);
        }

        $this->logPath = null;
    }

    /** @throws Throwable When fixture setup or the operation under test throws */
    public function testDeclaresTheLoggerFactoryContract(): void
    {
        $factory = new ReflectionClass(LoggerFactory::class);
        $constructor = $factory->getConstructor();
        $create = $factory->getMethod('create');

        self::assertTrue($factory->isFinal());
        self::assertTrue($factory->isReadOnly());
        self::assertNull($constructor);
        self::assertTrue($create->isPublic());
        self::assertFalse($create->isStatic());
        self::assertSame(LoggerFactory::class, $create->getDeclaringClass()->getName());
        self::assertSame(2, $create->getNumberOfRequiredParameters());
        self::assertSame(5, $create->getNumberOfParameters());
        self::assertSame(LogLevel::INFO, $create->getParameters()[2]->getDefaultValue());
        self::assertSame('?' . FormatterInterface::class, (string) $create->getParameters()[3]->getType());
        self::assertNull($create->getParameters()[3]->getDefaultValue());
        self::assertSame('processors', $create->getParameters()[4]->getName());
        self::assertSame('array', (string) $create->getParameters()[4]->getType());
        self::assertSame([], $create->getParameters()[4]->getDefaultValue());
        self::assertSame(LoggerInterface::class, (string) $create->getReturnType());
    }

    /**
     * These assertions protect the public interface contract even when static types already imply it.
     *
     * @noinspection PhpConditionAlreadyCheckedInspection
     */
    public function testCreatesTheConfiguredMonologLogger(): void
    {
        $logger = new LoggerFactory()->create('super-kernel', 'php://stderr');

        self::assertInstanceOf(LoggerInterface::class, $logger);
        self::assertInstanceOf(Logger::class, $logger);
        self::assertSame('super-kernel', $logger->getName());
        self::assertCount(1, $logger->getHandlers());

        $handler = $logger->getHandlers()[0];

        self::assertInstanceOf(StreamHandler::class, $handler);
        self::assertSame('php://stderr', $handler->getUrl());
        self::assertSame(Level::Info, $handler->getLevel());

        $logger->close();
    }

    public function testAppliesTheSelectedFormatterToTheStreamHandler(): void
    {
        $formatter = new LineFormatter('%message%');
        $logger = new LoggerFactory()->create(
            channel: 'console',
            stream: 'php://memory',
            formatter: $formatter,
        );
        self::assertInstanceOf(Logger::class, $logger);

        $handler = $logger->getHandlers()[0];
        self::assertInstanceOf(StreamHandler::class, $handler);
        self::assertSame($formatter, $handler->getFormatter());

        $logger->close();
    }

    public function testWritesOnlyRecordsAtOrAboveTheConfiguredLevel(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'super-kernel-logger-');
        self::assertNotFalse($path);
        $this->logPath = $path;

        $logger = new LoggerFactory()->create('audit', $path, LogLevel::WARNING);
        self::assertInstanceOf(Logger::class, $logger);

        $logger->info('Skipped {id}', [
            'id' => 41,
        ]);
        $logger->warning('Accepted {id}', [
            'id' => 42,
        ]);
        $logger->close();

        $contents = file_get_contents($path);
        self::assertNotFalse($contents);
        self::assertStringNotContainsString('Skipped', $contents);
        self::assertStringContainsString('audit.WARNING', $contents);
        self::assertStringContainsString('Accepted {id}', $contents);
        self::assertStringContainsString('"id":42', $contents);
    }

    public function testAddsTheDiagnosticContextProcessorToEveryLogger(): void
    {
        $logger = new LoggerFactory()->create('console', 'php://memory');
        self::assertInstanceOf(Logger::class, $logger);

        $processors = $logger->getProcessors();

        self::assertCount(1, $processors);
        self::assertInstanceOf(DiagnosticContextProcessor::class, $processors[0]);

        $logger->close();
    }

    public function testWritesTheDiagnosticFieldsOfTheCurrentExecution(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'super-kernel-logger-');
        self::assertNotFalse($path);
        $this->logPath = $path;

        $logger = new LoggerFactory()->create('console', $path, formatter: new ConsoleFormatter());

        try {
            DiagnosticContext::set('url.path', '/orders/42');
            $logger->error('Order 42 could not be loaded.');
            DiagnosticContext::clear();
            $logger->error('Outside the request.');
        } finally {
            DiagnosticContext::clear();
            $logger->close();
        }

        $contents = file_get_contents($path);
        self::assertNotFalse($contents);
        self::assertStringContainsString('[ERROR] Order 42 could not be loaded. url.path=/orders/42' . "\n", $contents);
        self::assertStringContainsString('[ERROR] Outside the request.' . "\n", $contents);
    }

    public function testCreatesANewLoggerForEveryCall(): void
    {
        $factory = new LoggerFactory();

        $first = $factory->create('first', 'php://memory');
        $second = $factory->create('second', 'php://memory');

        self::assertInstanceOf(Logger::class, $first);
        self::assertInstanceOf(Logger::class, $second);
        self::assertNotSame($first, $second);

        $first->close();
        $second->close();
    }

    /** @throws Throwable When fixture setup or the operation under test throws */
    public function testRunsTheGivenProcessorsInOrderAfterTheDiagnosticOne(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'super-kernel-logger-');
        self::assertNotFalse($path);
        $this->logPath = $path;
        $marker = new class() implements ProcessorInterface {
            public function __invoke(LogRecord $record): LogRecord
            {
                return $record->with(message: $record->message . ' [marked]');
            }
        };
        $logger = new LoggerFactory()->create(
            channel   : 'console',
            stream    : $path,
            formatter : new LineFormatter('%message%' . PHP_EOL),
            processors: [
                new PsrLogMessageProcessor(),
                $marker,
            ],
        );
        self::assertInstanceOf(Logger::class, $logger);

        $processors = $logger->getProcessors();

        self::assertCount(3, $processors);
        self::assertInstanceOf(DiagnosticContextProcessor::class, $processors[0]);
        self::assertInstanceOf(PsrLogMessageProcessor::class, $processors[1]);
        self::assertSame($marker, $processors[2]);

        $logger->info('User {id} signed in', [
            'id' => 42,
        ]);
        $logger->close();

        self::assertSame('User 42 signed in [marked]' . PHP_EOL, file_get_contents($path));
    }

    /** @return iterable<string, array{array<array-key, mixed>, string}> */
    public static function invalidProcessors(): iterable
    {
        yield 'not a processor' => [
            [
                new stdClass(),
            ],
            'The logger processor at index 0 must implement Monolog\\Processor\\ProcessorInterface; received stdClass.',
        ];

        yield 'not a list' => [
            [
                'interpolate' => new PsrLogMessageProcessor(),
            ],
            'The logger processors must be a list.',
        ];
    }

    /**
     * @param array<array-key, mixed> $processors
     */
    #[DataProvider('invalidProcessors')]
    public function testRejectsProcessorsThatAreNotAListOfMonologProcessors(array $processors, string $message): void
    {
        try {
            new LoggerFactory()->create('console', 'php://memory', processors: $processors);
            self::fail('Expected the processors to be rejected.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame($message, $exception->getMessage());
        }
    }

    public function testRejectsAnUnknownMinimumLevel(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new LoggerFactory()->create('invalid', 'php://memory', 'unknown');
    }
}
