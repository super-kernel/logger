<?php

declare(strict_types=1);

namespace SuperKernel\Logger\Tests\Unit;

use DateTimeImmutable;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;
use SuperKernel\Context\DiagnosticContext;
use SuperKernel\Logger\Constants\RecordExtraName;
use SuperKernel\Logger\Processor\DiagnosticContextProcessor;

final class DiagnosticContextProcessorTest extends TestCase
{
    protected function tearDown(): void
    {
        DiagnosticContext::clear();
    }

    public function testLeavesARecordUnchangedWithoutDiagnosticFields(): void
    {
        $record = self::record();

        self::assertSame($record, new DiagnosticContextProcessor()($record));
    }

    public function testAddsTheDiagnosticFieldsNextToTheExistingExtraData(): void
    {
        DiagnosticContext::set('http.request.method', 'GET');
        DiagnosticContext::set('url.path', '/missing');

        $record = new DiagnosticContextProcessor()(self::record());

        self::assertSame([
            'worker_id'                               => 7,
            RecordExtraName::DiagnosticContext->value => [
                'http.request.method' => 'GET',
                'url.path'            => '/missing',
            ],
        ], $record->extra);
        self::assertSame([
            'id' => 42,
        ], $record->context);
    }

    private static function record(): LogRecord
    {
        return new LogRecord(
            datetime: new DateTimeImmutable('2026-08-18T03:05:46.007+00:00'),
            channel: 'super-kernel',
            level: Level::Warning,
            message: 'Not Found',
            context: [
                'id' => 42,
            ],
            extra: [
                'worker_id' => 7,
            ],
        );
    }
}
