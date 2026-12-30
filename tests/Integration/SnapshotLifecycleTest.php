<?php
declare(strict_types=1);

namespace MonkeysLegion\Live\Tests\Integration;

use MonkeysLegion\Http\Message\ServerRequest;
use MonkeysLegion\Http\Message\Stream;
use MonkeysLegion\Http\Message\Uri;
use MonkeysLegion\Live\Attributes\Action;
use MonkeysLegion\Live\Attributes\State;
use MonkeysLegion\Live\LiveComponent;
use MonkeysLegion\Live\LiveServiceProvider;
use MonkeysLegion\Live\Snapshot;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class SnapshotLifecycleTest extends TestCase
{
    private const string APP_KEY = 'test-key-for-snapshot-lifecycle';
    private const int TTL = 120;

    protected function setUp(): void
    {
        SnapshotLifecycleCounter::$constructed = 0;
        SnapshotLifecycleCounter::$hydrated = 0;
        SnapshotLifecycleCounter::$actions = 0;
    }

    #[DataProvider('renderModes')]
    public function test_initial_and_renewed_snapshots_round_trip(bool $lazy): void
    {
        $provider = $this->provider();
        $html = $provider->getDirectiveProvider()->renderComponent(SnapshotLifecycleCounter::class, lazy: $lazy);
        self::assertSame(1, preg_match('/data-ml-snapshot="([^"]+)"/', $html, $matches));
        $initial = json_decode(html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(self::TTL, $initial['expiresAt'] - $initial['issuedAt']);

        // Simulate a legitimate snapshot issued earlier so renewal can be measured without sleeping.
        $prior = (new Snapshot($initial['component'], $initial['id'], $initial['state'], meta: $initial['meta']))
            ->sign(self::APP_KEY, self::TTL, $initial['issuedAt'] - 30);
        $first = $this->post($provider, [...$prior->toArray(), 'calls' => [['method' => 'increment']]]);
        self::assertSame(200, $first->getStatusCode());
        $renewed = json_decode((string) $first->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($initial['id'], $renewed['id']);
        self::assertSame($initial['component'], $renewed['component']);
        self::assertSame(self::TTL, $renewed['expiresAt'] - $renewed['issuedAt']);
        self::assertGreaterThan($prior->expiresAt, $renewed['expiresAt']);
        self::assertSame(1, $renewed['state']['count']);

        $second = $this->post($provider, $renewed);
        self::assertSame(200, $second->getStatusCode());
        self::assertSame(2, SnapshotLifecycleCounter::$hydrated);
        self::assertSame(1, SnapshotLifecycleCounter::$actions);

        // The actual initial markup must also be accepted by the middleware unchanged.
        self::assertSame(200, $this->post($provider, $initial)->getStatusCode());
    }

    /** @return iterable<string, array{bool}> */
    public static function renderModes(): iterable
    {
        yield 'regular render' => [false];
        yield 'lazy placeholder' => [true];
    }

    public function test_invalid_snapshots_stop_before_component_lifecycle(): void
    {
        $provider = $this->provider();
        $expired = (new Snapshot(SnapshotLifecycleCounter::class, 'lc_expired', ['count' => 0]))
            ->sign(self::APP_KEY, self::TTL, time() - self::TTL);
        $otherKey = (new Snapshot(SnapshotLifecycleCounter::class, 'lc_other_key', ['count' => 0]))
            ->sign('another-application-test-key', self::TTL);
        $requests = [
            [...$expired->toArray(), 'calls' => [['method' => 'increment']]],
            $otherKey->toArray(),
            ['expiresAt' => 'invalid'],
            'null',
            '{',
        ];
        foreach ($requests as $body) {
            self::assertSame(419, $this->post($provider, $body)->getStatusCode());
        }
        self::assertSame(0, SnapshotLifecycleCounter::$constructed);
        self::assertSame(0, SnapshotLifecycleCounter::$hydrated);
        self::assertSame(0, SnapshotLifecycleCounter::$actions);
    }

    private function provider(): LiveServiceProvider
    {
        return (new LiveServiceProvider(self::APP_KEY, snapshotTtl: self::TTL))
            ->registerComponent(SnapshotLifecycleCounter::class);
    }

    /** @param array<string, mixed>|string $body */
    private function post(LiveServiceProvider $provider, array|string $body): ResponseInterface
    {
        $json = is_array($body) ? json_encode($body, JSON_THROW_ON_ERROR) : $body;
        $request = new ServerRequest('POST', new Uri('/_live'), Stream::createFromString($json));
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::never())->method('handle');

        return $provider->getMiddleware()->process($request, $handler);
    }
}

final class SnapshotLifecycleCounter extends LiveComponent
{
    public static int $constructed = 0;
    public static int $hydrated = 0;
    public static int $actions = 0;

    #[State]
    public int $count = 0;

    public function __construct()
    {
        parent::__construct();
        self::$constructed++;
    }

    public function hydrate(): void
    {
        self::$hydrated++;
    }

    #[Action]
    public function increment(): void
    {
        self::$actions++;
        $this->count++;
    }

    public function render(): string
    {
        return "<div>{$this->count}</div>";
    }
}
