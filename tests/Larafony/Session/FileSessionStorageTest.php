<?php

namespace Larafony\Framework\Tests\Session;

use Larafony\Framework\Config\Contracts\ConfigContract;
use Larafony\Framework\Encryption\KeyGenerator;
use Larafony\Framework\Storage\Session\Handlers\FileSessionHandler;
use Larafony\Framework\Storage\Session\SessionSecurity;
use Larafony\Framework\Web\Application;
use Larafony\Framework\Tests\TestCase;

class FileSessionStorageTest extends TestCase
{
    private Application $app;
    private string $tempDir;
    private FileSessionHandler $storage;
    private SessionSecurity $security;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app = Application::instance();

        $config = $this->createStub(ConfigContract::class);
        $config->method('get')->willReturn(new KeyGenerator()->generateKey());
        $this->app->set(ConfigContract::class, $config);

        $this->tempDir = sys_get_temp_dir() . '/sessions_' . uniqid();
        mkdir($this->tempDir);

        $this->security = new SessionSecurity();
        $this->storage = new FileSessionHandler($this->tempDir, $this->security);
    }
    public function tearDown(): void
    {
        parent::tearDown();
        array_map('unlink', glob($this->tempDir . '/*'));
        rmdir($this->tempDir);
    }

    public function testOpenClose()
    {
        $this->assertTrue( $this->storage->open( 'test', 'test' ) );
        $this->assertTrue( $this->storage->close() );
    }



    public function testCanWriteAndReadSession(): void
    {
        $id = 'test-session';
        $data = ['user_id' => 1, 'name' => 'Test'];

        $this->storage->write($id, json_encode($data));
        $result = $this->storage->read($id);

        $this->assertEquals(json_encode($data), $result);
    }

    public function testReturnsEmptyArrayForNonexistentSession(): void
    {
        $result = $this->storage->read('nonexistent');
        $this->assertEquals('', $result);
    }

    public function testCanDestroySession(): void
    {
        $id = 'test-session';
        $data = ['test' => 'data'];

        $this->storage->write($id, json_encode($data));
        $this->storage->destroy($id);

        $result = $this->storage->read($id);
        $this->assertEquals('', $result);
    }

    public function testGarbageCollectionRemovesOldSessions(): void
    {
        $id1 = 'session1';
        $id2 = 'session2';

        $this->storage->write($id1, json_encode(['test' => 'data1']));
        $this->storage->write($id2, json_encode(['test' => 'data2']));

        touch($this->tempDir . '/sess_' . $id1, time() - 3600);

        $this->storage->gc(1800);

        $this->assertEquals('', $this->storage->read($id1));
        $this->assertNotEquals('', $this->storage->read($id2));
    }

    public function testValidateIdAcceptsOnlyExistingSessions(): void
    {
        $this->storage->write('known-id', 'data');

        $this->assertTrue($this->storage->validateId('known-id'));
        $this->assertFalse($this->storage->validateId('attacker-chosen-id'));
    }

    public function testIdsThatAreNotPlainTokensNeverReachTheFilesystem(): void
    {
        $outside = dirname($this->tempDir) . '/sess_outside_' . uniqid();
        $id = '../' . substr(basename($outside), 5);

        $this->assertFalse($this->storage->write($id, 'data'));
        $this->assertFileDoesNotExist($outside);

        file_put_contents($outside, 'secret');
        try {
            $this->assertSame('', $this->storage->read($id));
            $this->assertFalse($this->storage->validateId($id));
            $this->assertFalse($this->storage->updateTimestamp($id, 'data'));
            $this->assertTrue($this->storage->destroy($id));
            $this->assertFileExists($outside);
        } finally {
            unlink($outside);
        }
    }

    public function testUpdateTimestampKeepsSessionAlive(): void
    {
        $this->storage->write('known-id', 'data');
        touch($this->tempDir . '/sess_known-id', time() - 3600);

        $this->assertTrue($this->storage->updateTimestamp('known-id', 'data'));
        $this->storage->gc(1800);

        $this->assertNotSame('', $this->storage->read('known-id'));
    }

    public function testCreateSidReturnsFreshWellFormedIds(): void
    {
        $first = $this->storage->create_sid();
        $second = $this->storage->create_sid();

        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $first);
        $this->assertNotSame($first, $second);
        // An id the handler has just created is not a stored session yet
        $this->assertFalse($this->storage->validateId($first));
    }

    /**
     * PHP 8.6 sends a new session that stayed empty to updateTimestamp() instead of write()
     */
    public function testUpdateTimestampStoresSessionThatWasNeverWritten(): void
    {
        $id = $this->storage->create_sid();

        $this->assertTrue($this->storage->updateTimestamp($id, ''));

        $this->assertTrue($this->storage->validateId($id));
        $this->assertNotSame('', file_get_contents($this->tempDir . '/sess_' . $id));
        $this->assertSame('', $this->storage->read($id));
    }

    public function testEmptySessionFileReadsAsEmptySession(): void
    {
        touch($this->tempDir . '/sess_emptyfile');

        $this->assertSame('', $this->storage->read('emptyfile'));
    }

    public function testUpdateTimestampRejectsMalformedIds(): void
    {
        $this->assertFalse($this->storage->updateTimestamp('../escape', 'data'));
    }
}
