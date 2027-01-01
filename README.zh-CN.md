<p align="right">
  <a href="README.md">English</a> | <strong>中文文档</strong>
</p>

# SuperKernel Logger

`super-kernel/logger` 提供 SuperKernel 各个包写入的标准输出日志记录器，以及用于创建应用自有 Monolog 日志记录器的工厂。

## 安装

```bash
composer require super-kernel/logger
```

本包使用 Monolog，除 PHP 外没有其他要求。标准输出日志记录器是一个容器服务：它从 `skernel build` 生成的元数据中发现，因此项目需要用 SKERNEL 构建。

## 提供的能力

- `StdoutLoggerInterface`，以易读的控制台格式把 `INFO` 及以上级别写到标准输出。
- 在交互式终端上使用颜色，其他情况下输出纯文本。
- `LoggerFactory`，按通道、流、级别、可选的格式化器和可选的 Monolog 处理器创建带一个流处理器的 Monolog 日志记录器。
- `ConsoleFormatter`，即控制台格式，可用于你自己的日志记录器。
- 通过应用的 `#[Provider]` 替换标准输出日志记录器。
- 来自 `super-kernel/context` 的当前执行的诊断字段，例如正在处理的 HTTP 请求的方法和路径，会出现在 `LoggerFactory` 创建的日志记录器的每条记录上。

它不会：

- 绑定 `Psr\Log\LoggerInterface`，该服务由应用选择；
- 在默认的控制台日志记录器中替换占位符或显示 PSR-3 上下文；替换实现可以加入 Monolog 的 `PsrLogMessageProcessor`；
- 读取环境文件、脱敏数据、轮转文件或缓冲记录；
- 把记录发送到远程服务或异步写入。

## 快速开始

从一个服务写入标准输出日志记录器。将它保存为 `src/Billing/InvoiceImporter.php`：

```php
<?php

declare(strict_types=1);

namespace Src\Billing;

use SuperKernel\Contract\StdoutLoggerInterface;

final readonly class InvoiceImporter
{
    public function __construct(private StdoutLoggerInterface $logger)
    {
    }

    public function import(string $invoiceNumber): void
    {
        $this->logger->debug("Reading invoice {$invoiceNumber}.");
        $this->logger->info("Invoice {$invoiceNumber} imported.");
    }
}
```

从脚本中使用该服务。将它保存为 `bin/import.php`：

```php
<?php

declare(strict_types=1);

use Src\Billing\InvoiceImporter;
use SuperKernel\Context\ApplicationContext;

require dirname(__DIR__) . '/vendor/autoload.php';

ApplicationContext::getContainer()->get(InvoiceImporter::class)->import('INV-1001');
```

构建项目并运行脚本：

```bash
skernel build
skernel php bin/import.php
```

它会打印类似 `2026-11-10T10:56:25.283+00:00 [INFO] Invoice INV-1001 imported.` 的一行；`DEBUG` 记录低于阈值。

### 替换标准输出日志记录器

应用用自己的、带有 `#[Provider(StdoutLoggerInterface::class)]` 的类替换日志记录器。下面这个类保留控制台格式，并加入 Monolog 的 `PsrLogMessageProcessor`，使占位符按上下文替换。将它保存为 `src/Logging/InterpolatingStdoutLogger.php`：

```php
<?php

declare(strict_types=1);

namespace Src\Logging;

use Monolog\Processor\PsrLogMessageProcessor;
use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;
use Stringable;
use SuperKernel\Attribute\Provider;
use SuperKernel\Contract\StdoutLoggerInterface;
use SuperKernel\Logger\Factory\LoggerFactory;
use SuperKernel\Logger\Formatter\ConsoleFormatter;

#[Provider(StdoutLoggerInterface::class)]
final class InterpolatingStdoutLogger implements StdoutLoggerInterface
{
    use LoggerTrait;

    private LoggerInterface $logger;

    public function __construct(LoggerFactory $loggerFactory)
    {
        $this->logger = $loggerFactory->create(
            channel   : 'app',
            stream    : 'php://stdout',
            formatter : new ConsoleFormatter(),
            processors: [
                new PsrLogMessageProcessor(),
            ],
        );
    }

    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $this->logger->log($level, $message, $context);
    }
}
```

重新运行 `skernel build`。此后 `$logger->info('User {id} signed in', ['id' => 42])` 会打印例如 `2026-11-10T10:56:25.283+00:00 [INFO] User 42 signed in` 的一行。需要颜色时传入 `new ConsoleFormatter(decorated: true)`；流、级别和处理器按应用的需要选择。

## 公开接口

| 名称 | 类别 | 用途 |
| --- | --- | --- |
| `SuperKernel\Contract\StdoutLoggerInterface` | 接口 | 由容器提供；写到标准输出的 PSR-3 日志记录器。 |
| `SuperKernel\Logger\Factory\LoggerFactory` | 类 | `create()` 按通道、流、最低级别、可选的格式化器和可选的 Monolog 处理器列表返回一个新的 Monolog 日志记录器；这些处理器在诊断处理器之后运行。 |
| `SuperKernel\Logger\Formatter\ConsoleFormatter` | 类 | 把记录格式化为 `<timestamp> [<LEVEL>] <message>`，后跟它的诊断字段，`decorated` 为 `true` 时使用颜色。 |
| `SuperKernel\Logger\Processor\DiagnosticContextProcessor` | 类 | 把当前执行的诊断字段加入记录的附加数据；`LoggerFactory` 创建的每个日志记录器都带有它。 |
| `SuperKernel\Logger\Constants\RecordExtraName` | 枚举 | `DiagnosticContext` 是保存诊断字段的附加数据的名称 `diagnostic_context`，供你自己的格式化器使用。 |

## 需要了解的行为

- 标准输出日志记录器写到 `php://stdout`，因此它的记录会与命令自己的输出混在一起。当标准输出必须保持机器可读时，请把它替换为写到 `php://stderr` 或文件的日志记录器。
- 控制台格式按原样显示消息：`{id}` 之类的占位符不会被替换，PSR-3 上下文和其他附加数据也不会显示。像上面那样带有 `PsrLogMessageProcessor` 的替换日志记录器会替换占位符。
- 诊断字段以 `name=value` 的形式跟在消息第一行之后，例如 `[WARNING] 404 Not Found http.request.method=GET url.path=/missing`，因此它们会留在堆栈信息的上方。值为空，或包含空白、引号、等号、反斜杠或控制字符时，会加引号并转义；使用颜色时，字段以淡色显示。没有字段的记录保持不变。
- 只有当标准输出是终端、`NO_COLOR` 未设置并且 `TERM` 不是 `dumb` 时才使用颜色。
- 用带有 `#[Provider(StdoutLoggerInterface::class)]` 的类替换日志记录器。为该接口再声明一个 `#[FactoryProvider]` 会使每次查找都失败，并报告 `Factory provider for SuperKernel\Contract\StdoutLoggerInterface is declared by both <class> and SuperKernel\Logger\Provider\StdoutLoggerProvider.`
- 添加或修改替换实现之后，请重新运行 `skernel build`，或者用会先构建的 `skernel run` 启动。
- `LoggerFactory::create()` 对未知级别，或对不是 `Monolog\Processor\ProcessorInterface` 列表的处理器，抛出 `Psr\Log\InvalidArgumentException`，例如 `The logger processor at index 0 must implement Monolog\Processor\ProcessorInterface; received stdClass.`；无法打开或写入的流在写入第一条记录时失败。

## 文档

开发者文档介绍了控制台格式、创建日志记录器和绑定 `LoggerInterface`、替换标准输出日志记录器，以及如何保持机器可读的输出干净：[SuperKernel Logger](https://github.com/super-kernel/.github/blob/main/docs/zh-CN/components/logger.md)。

## 许可证

基于 MIT 许可证发布，详见 [LICENSE](LICENSE)。
