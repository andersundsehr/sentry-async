<?php

declare(strict_types=1);

namespace AUS\SentryAsync\Tests\Command;

use AUS\SentryAsync\Command\FlushCommand;
use AUS\SentryAsync\Entry\Entry;
use AUS\SentryAsync\Tests\Fixtures\InMemoryQueue;
use GuzzleHttp\Client;
use Http\Discovery\Psr18ClientDiscovery;
use JsonException;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Sentry\ClientBuilder;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

use function fclose;
use function file;
use function fsockopen;
use function is_resource;
use function json_decode;
use function proc_close;
use function proc_open;
use function proc_terminate;
use function sprintf;
use function stream_socket_get_name;
use function stream_socket_server;
use function strrpos;
use function substr;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;
use function usleep;

use const FILE_IGNORE_NEW_LINES;
use const FILE_SKIP_EMPTY_LINES;
use const JSON_THROW_ON_ERROR;
use const PHP_BINARY;

/**
 * Sends the queued envelopes through the HTTP client and PSR-17 factory found by php-http/discovery
 * to a fake Sentry endpoint served by PHP's built-in web server.
 */
final class FlushCommandTest extends TestCase
{
    /** @var resource|null */
    private $server;

    /** @var array<int, resource> */
    private array $pipes = [];

    private string $captureFile = '';

    private int $port = 0;

    protected function setUp(): void
    {
        $this->port = $this->findFreePort();
        $this->captureFile = (string)tempnam(sys_get_temp_dir(), 'sentry-async-capture-');

        $server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $this->port, __DIR__ . '/../Fixtures/sentry-endpoint.php'],
            [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
            $this->pipes,
            null,
            ['SENTRY_ASYNC_CAPTURE_FILE' => $this->captureFile],
        );
        if (!is_resource($server)) {
            throw new RuntimeException('Could not start the built-in web server');
        }

        $this->server = $server;
        $this->waitForServer();
    }

    protected function tearDown(): void
    {
        foreach ($this->pipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }

        $this->pipes = [];

        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }

        $this->server = null;

        @unlink($this->captureFile);
    }

    /**
     * @throws JsonException
     */
    #[RequiresPhpExtension('zlib')]
    public function testQueuedEntriesAreSentToTheSentryEnvelopeEndpointAndRemoved(): void
    {
        self::assertInstanceOf(Client::class, Psr18ClientDiscovery::find(), 'the envelopes must be sent through Guzzle');

        $dsn = sprintf('http://public@127.0.0.1:%d/1', $this->port);
        $sentryClient = ClientBuilder::create(['dsn' => $dsn, 'default_integrations' => false])->getClient();
        $queue = new InMemoryQueue([new Entry('{"dsn":"https:\/\/123@sentry-dummy\/1"}')]);

        $commandTester = new CommandTester(new FlushCommand($queue, $sentryClient));
        $exitCode = $commandTester->execute([]);

        self::assertSame(Command::SUCCESS, $exitCode, $commandTester->getDisplay());
        self::assertSame(0, $queue->count(), 'successfully sent entries must be removed from the queue');

        self::assertSame(
            [
                // the gzip capability probe: an envelope without items
                [
                    'method' => 'POST',
                    'uri' => '/api/1/envelope/',
                    'contentType' => 'application/x-sentry-envelope',
                    'contentEncoding' => 'gzip',
                    'body' => sprintf('{"dsn":"%s"}' . "\n", $dsn),
                ],
                [
                    'method' => 'POST',
                    'uri' => '/api/1/envelope/',
                    'contentType' => 'application/x-sentry-envelope',
                    'contentEncoding' => 'gzip',
                    'body' => sprintf('{"dsn":"%s"}', $dsn),
                ],
            ],
            $this->capturedRequests()
        );
    }

    private function findFreePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if (!is_resource($socket)) {
            throw new RuntimeException('Could not find a free port');
        }

        $name = (string)stream_socket_get_name($socket, false);
        fclose($socket);

        return (int)substr($name, (int)strrpos($name, ':') + 1);
    }

    private function waitForServer(): void
    {
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $connection = @fsockopen('127.0.0.1', $this->port);
            if (is_resource($connection)) {
                fclose($connection);
                return;
            }

            usleep(100_000);
        }

        throw new RuntimeException(sprintf('Built-in web server did not start on port %d', $this->port));
    }

    /**
     * @return list<mixed>
     * @throws JsonException
     */
    private function capturedRequests(): array
    {
        $requests = [];
        foreach (file($this->captureFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $requests[] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        }

        return $requests;
    }
}
