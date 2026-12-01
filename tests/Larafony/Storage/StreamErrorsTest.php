<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\Storage;

use Larafony\Framework\Core\Helpers\FileSystem;
use Larafony\Framework\Http\Factories\StreamFactory;
use Larafony\Framework\Mail\Exceptions\TransportError;
use Larafony\Framework\Mail\Transport\SmtpConnection;
use Larafony\Framework\Storage\File;
use Larafony\Framework\Storage\StreamContext;
use Larafony\Framework\Tests\TestCase;
use RuntimeException;
use StreamException;

/**
 * PHP 8.6 structured stream errors: failures surface as exceptions or return values, never as warnings
 * (the suite fails on warnings, so a leaked one breaks these tests).
 */
final class StreamErrorsTest extends TestCase
{
    private string $missing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->missing = sys_get_temp_dir() . '/larafony-missing-' . bin2hex(random_bytes(6)) . '/file.txt';
    }

    public function testThrowingContextTurnsFailedOpenIntoException(): void
    {
        $this->expectException(StreamException::class);

        file_get_contents($this->missing, false, StreamContext::throwing());
    }

    public function testSilentContextReportsFailureOnlyThroughReturnValue(): void
    {
        $this->assertFalse(file_get_contents($this->missing, false, StreamContext::silent()));
    }

    public function testEnsureFileExistsExplainsWhyTheFileCannotBeRead(): void
    {
        try {
            File::ensureFileExists($this->missing);
            $this->fail('RuntimeException expected');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString("Unable to read file: {$this->missing}", $e->getMessage());
            $this->assertStringContainsString('No such file or directory', $e->getMessage());
            $this->assertInstanceOf(StreamException::class, $e->getPrevious());
        }
    }

    public function testEnsureFileExistsAcceptsReadableFile(): void
    {
        File::ensureFileExists(__FILE__);

        $this->addToAssertionCount(1);
    }

    public function testTryGetFileContentFallsBackToEmptyString(): void
    {
        $this->assertSame('', FileSystem::tryGetFileContent($this->missing));
        $this->assertStringContainsString('StreamErrorsTest', FileSystem::tryGetFileContent(__FILE__));
    }

    public function testStreamFactoryThrowsForFileThatCannotBeOpened(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Unable to open {$this->missing}");

        new StreamFactory()->createStreamFromFile($this->missing);
    }

    public function testStreamFactoryOpensExistingFile(): void
    {
        $stream = new StreamFactory()->createStreamFromFile(__FILE__);

        $this->assertStringStartsWith('<?php', (string) $stream);
    }

    public function testSmtpWriteToDroppedConnectionIsReported(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $this->assertIsResource($server);
        $name = (string) stream_socket_get_name($server, false);
        $port = (int) substr($name, strrpos($name, ':') + 1);

        $connection = SmtpConnection::create('127.0.0.1', $port, 2);
        $peer = stream_socket_accept($server, 2);
        $this->assertIsResource($peer);

        $connection->write("EHLO localhost\r\n");
        $this->assertSame("EHLO localhost\r\n", fread($peer, 64));

        fclose($peer);
        fclose($server);

        $this->expectException(TransportError::class);

        // the first write after the peer went away may still land in the kernel buffer
        for ($i = 0; $i < 5; $i++) {
            usleep(20_000);
            $connection->write("NOOP\r\n");
        }
    }
}
