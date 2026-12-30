<?php
declare(strict_types=1);

namespace MonkeysLegion\Live\Tests\Integration;

use MonkeysLegion\Http\Message\ServerRequest;
use MonkeysLegion\Http\Message\Stream;
use MonkeysLegion\Http\Message\Uri;
use MonkeysLegion\Live\Attributes\Action;
use MonkeysLegion\Live\Attributes\RequiresPermission;
use MonkeysLegion\Live\Contracts\ActionAuthorizer;
use MonkeysLegion\Live\LiveComponent;
use MonkeysLegion\Live\LiveServiceProvider;
use MonkeysLegion\Live\Snapshot;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class ActionAuthorizationTest extends TestCase
{
    private const string KEY = 'test-key-for-action-authorization';

    public function test_http_dispatch_requires_an_explicit_grant(): void
    {
        $policy = new class implements ActionAuthorizer {
            public function allows(ServerRequestInterface $request, string $permission): bool
            {
                return $request->getAttribute('test-principal') === 'editor' && $permission === 'note.edit';
            }
        };
        $configured = (new LiveServiceProvider(self::KEY, actionAuthorizer: $policy))
            ->registerComponent(AuthorizationFixture::class);
        $default = (new LiveServiceProvider(self::KEY))->registerComponent(AuthorizationFixture::class);
        foreach ([[$default, 'editor', 403], [$configured, 'reader', 403], [$configured, 'editor', 200], [$configured, 'reader', 403]] as [$provider, $principal, $status]) {
            AuthorizationFixture::$events = [];
            $snapshot = (new Snapshot(AuthorizationFixture::class, 'test_note', []))->sign(self::KEY);
            $request = (new ServerRequest('POST', new Uri('/_live'), Stream::createFromString('')))
                ->withAttribute('test-principal', $principal)
                ->withParsedBody([...$snapshot->toArray(), 'calls' => [['method' => 'preview'], ['method' => 'edit']]]);
            $next = $this->createMock(RequestHandlerInterface::class);
            $next->expects(self::never())->method('handle');

            self::assertSame($status, $provider->getMiddleware()->process($request, $next)->getStatusCode());
            self::assertSame($status === 200 ? ['hydrate', 'preview', 'edit'] : [], AuthorizationFixture::$events);
        }
    }
}

final class AuthorizationFixture extends LiveComponent
{
    /** @var list<string> */
    public static array $events = [];

    public function hydrate(): void
    {
        self::$events[] = 'hydrate';
    }

    #[Action]
    public function preview(): void
    {
        self::$events[] = 'preview';
    }

    #[Action]
    #[RequiresPermission('note.edit')]
    public function edit(): void
    {
        self::$events[] = 'edit';
    }

    public function render(): string
    {
        return '<div>Note</div>';
    }
}
