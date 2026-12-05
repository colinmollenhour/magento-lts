<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Mage\Core\Model\Session;

use Mage;
use Mage_Core_Model_App;
use Mage_Core_Model_Session_Abstract as Subject;
use Mage_Core_Model_Store;
use OpenMage\Tests\Unit\OpenMageTest;
use OpenMage\Tests\Unit\Traits\DataProvider\Mage\Core\Model\Session\SessionIdFromUrlTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use ReflectionProperty;

/**
 * A session id in the URL (SID) only carries an existing session from one store domain to another
 */
final class SessionIdFromUrlTest extends OpenMageTest
{
    use SessionIdFromUrlTrait;

    private const SESSION_NAME = 'om_frontend';

    private string $savePath = '';

    /** Set by the tests that run with #[RunInSeparateProcess] */
    private bool $inSeparateProcess = false;

    /**
     * @param array<string, bool> $sessionHosts
     */
    #[DataProvider('provideCanAdoptSessionIdFromUrl')]
    public function testCanAdoptSessionIdFromUrl(bool $expected, array $sessionHosts, string $refererHost, string $currentHost): void
    {
        self::assertSame($expected, $this->createSession()->canAdoptSessionIdFromUrl($sessionHosts, $refererHost, $currentHost));
    }

    /**
     * Runs real PHP sessions with the files save handler, so each case gets its own process
     *
     * @param 'cookie'|'new'|'url' $expected
     */
    #[DataProvider('provideStartWithSessionIdFromUrl')]
    #[RunInSeparateProcess]
    public function testStartWithSessionIdFromUrl(
        string $expected,
        string $currentHost,
        ?string $referer,
        string $urlSessionId,
        ?string $cookieSessionId,
    ): void {
        $this->inSeparateProcess = true;
        $this->addStores(['a.example', 'b.example', 'c.example']);

        // Earlier requests: the session the URL names was opened on a.example, the browser's own on the current host
        $ids = [
            'url' => $this->runRequest('a.example', ['probe' => 'url']),
            'cookie' => $this->runRequest($currentHost, ['probe' => 'cookie']),
        ];
        $sid = $ids[$urlSessionId] ?? $urlSessionId;

        $this->runRequest($currentHost, null, $referer, $sid, $cookieSessionId === null ? null : $ids[$cookieSessionId]);

        $id = session_id();
        $probe = $_SESSION['probe'] ?? null;
        // Mage_Core_Model_Session_Abstract_Varien::SESSION_HOSTS_KEY, stored in sessions so it must not change
        $hosts = $_SESSION['_session_hosts'] ?? [];
        session_write_close();

        match ($expected) {
            'url' => self::assertSame([$ids['url'], 'url'], [$id, $probe]),
            'cookie' => self::assertSame([$ids['cookie'], 'cookie'], [$id, $probe]),
            'new' => self::assertSame([false, false, null], [$id === $ids['url'], $id === $sid, $probe]),
        };
        self::assertArrayHasKey($currentHost, $hosts);
    }

    #[RunInSeparateProcess]
    public function testSessionIdInUrlMustBeAString(): void
    {
        $this->inSeparateProcess = true;
        $this->addStores(['a.example', 'b.example']);
        $this->runRequest('b.example', null, 'https://a.example/', null, null, ['not', 'a', 'string']);

        self::assertNotSame('', session_id());
        session_write_close();
    }

    protected function tearDown(): void
    {
        if ($this->savePath !== '' && is_dir($this->savePath)) {
            $files = glob($this->savePath . '/sess_*');
            array_map(unlink(...), $files === false ? [] : $files);
            rmdir($this->savePath);
        }

        // In a separate process Mage::app() puts its error handler above PHPUnit's: take it off so PHPUnit restores its own.
        // Only there: in the main process the handler belongs to the whole run, and removing it lets the PHP warnings
        // that it logs fail later tests.
        if ($this->inSeparateProcess) {
            $handler = set_error_handler(static fn(): bool => false);
            restore_error_handler();
            if ($handler === 'mageCoreErrorHandler') {
                restore_error_handler();
            }
        }

        parent::tearDown();
    }

    /**
     * Start the session as a storefront request would, then optionally store data and close it
     *
     * @param  null|array<string, string> $data
     * @param  null|list<string>          $urlSessionId SID that is not a string
     * @return string                     session id
     */
    private function runRequest(
        string $host,
        ?array $data,
        ?string $referer = null,
        ?string $sessionId = null,
        ?string $cookieSessionId = null,
        ?array $urlSessionId = null,
    ): string {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        unset($GLOBALS['_SESSION']);
        session_id('');
        $_SERVER['HTTP_HOST'] = $host;
        unset($_SERVER['HTTP_REFERER'], $_SERVER['HTTPS']);
        if ($referer !== null) {
            $_SERVER['HTTP_REFERER'] = $referer;
        }

        $_GET = [];
        if ($sessionId !== null || $urlSessionId !== null) {
            $_GET['SID'] = $urlSessionId ?? $sessionId;
        }

        $_COOKIE = $cookieSessionId === null ? [] : [self::SESSION_NAME => $cookieSessionId];

        $this->createSession()->start(self::SESSION_NAME);
        $id = (string) session_id();

        if ($data !== null) {
            foreach ($data as $key => $value) {
                $_SESSION[$key] = $value;
            }

            session_write_close();
        }

        return $id;
    }

    private function createSession(): Subject
    {
        if ($this->savePath === '') {
            $this->savePath = sys_get_temp_dir() . '/om-session-test-' . bin2hex(random_bytes(6));
            mkdir($this->savePath);
        }

        $savePath = $this->savePath;

        return new class ($savePath) extends Subject {
            public function __construct(private readonly string $testSavePath)
            {
                parent::__construct();
            }

            public function getSessionSaveMethod(): string
            {
                return 'files';
            }

            public function getSessionSavePath(): string
            {
                return $this->testSavePath;
            }
        };
    }

    /**
     * @param list<string> $hosts store domains
     */
    private function addStores(array $hosts): void
    {
        $property = new ReflectionProperty(Mage_Core_Model_App::class, '_stores');
        /** @var array<int|string, Mage_Core_Model_Store> $stores */
        $stores = $property->getValue(Mage::app());
        foreach ($hosts as $index => $host) {
            $store = $this->createPartialMock(Mage_Core_Model_Store::class, ['getId', 'getBaseUrl']);
            $store->method('getId')->willReturn(9000 + $index);
            $store->method('getBaseUrl')->willReturn('https://' . $host . '/');
            $stores[9000 + $index] = $store;
        }

        $property->setValue(Mage::app(), $stores);
    }
}
