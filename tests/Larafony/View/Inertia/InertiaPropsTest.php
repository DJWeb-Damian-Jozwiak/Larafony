<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\View\Inertia;

use Larafony\Framework\Http\Factories\ServerRequestFactory;
use Larafony\Framework\View\Inertia\Inertia;
use Larafony\Framework\View\ViewManager;
use PHPUnit\Framework\TestCase;

class InertiaPropsTest extends TestCase
{
    /**
     * @param array<string, string> $headers
     */
    private function inertia(array $headers = []): Inertia
    {
        $request = new ServerRequestFactory()->createServerRequest('GET', 'http://localhost/feed')
            ->withHeader('X-Inertia', 'true');
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return new Inertia($request, $this->createStub(ViewManager::class));
    }

    /**
     * @param array<string, string> $only
     */
    private function partial(string $only = '', string $except = '', array $headers = []): Inertia
    {
        return $this->inertia(array_filter([
            'X-Inertia-Partial-Component' => 'Feed',
            'X-Inertia-Partial-Data' => $only,
            'X-Inertia-Partial-Except' => $except,
            ...$headers,
        ]));
    }

    /**
     * @param array<string, mixed> $props
     *
     * @return array<string, mixed>
     */
    private function page(Inertia $inertia, array $props): array
    {
        return json_decode((string) $inertia->render('Feed', $props)->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function neverCalled(): \Closure
    {
        return function (): never {
            $this->fail('Closure must not be evaluated');
        };
    }

    public function testPlainPageHasNoMetadata(): void
    {
        $page = $this->page($this->inertia(), ['posts' => []]);

        $this->assertSame(['component', 'props', 'url', 'version'], array_keys($page));
    }

    public function testStringsNamingFunctionsAreNotCalled(): void
    {
        $page = $this->page($this->inertia(), ['sort' => 'max', 'clock' => 'time']);

        $this->assertSame('max', $page['props']['sort']);
        $this->assertSame('time', $page['props']['clock']);
    }

    public function testCallableArraysAreNotCalled(): void
    {
        $callable = [self::class, 'secret'];
        $props = ['top' => $callable, 'filters' => ['sort' => $callable], 'lazy' => static fn () => ['inner' => $callable]];

        $page = $this->page($this->inertia(), $props);

        $this->assertSame($callable, $page['props']['top']);
        $this->assertSame($callable, $page['props']['filters']['sort']);
        $this->assertSame($callable, $page['props']['lazy']['inner']);
    }

    public static function secret(): string
    {
        return 'leaked';
    }

    public function testAlwaysPropIsIncludedInPartialReloadThatDidNotRequestIt(): void
    {
        $page = $this->page($this->partial('posts'), [
            'posts' => [1],
            'auth' => Inertia::always(fn () => ['id' => 1]),
            'other' => 'x',
        ]);

        $this->assertSame(['posts', 'auth', 'errors'], array_keys($page['props']));
        $this->assertSame(['id' => 1], $page['props']['auth']);
    }

    public function testOptionalPropIsSkippedAndNotAnnouncedOnFullVisit(): void
    {
        $page = $this->page($this->inertia(), ['users' => Inertia::optional($this->neverCalled())]);

        $this->assertArrayNotHasKey('users', $page['props']);
        $this->assertArrayNotHasKey('deferredProps', $page);
    }

    public function testOptionalPropIsResolvedWhenRequested(): void
    {
        $page = $this->page($this->partial('users'), ['users' => Inertia::optional(fn () => ['a'])]);

        $this->assertSame(['a'], $page['props']['users']);
    }

    public function testDeferredPropsAreAnnouncedByGroupAndNotEvaluated(): void
    {
        $page = $this->page($this->inertia(), [
            'posts' => [1],
            'stats' => Inertia::defer($this->neverCalled()),
            'chart' => Inertia::defer($this->neverCalled()),
            'audit' => Inertia::defer($this->neverCalled(), 'slow'),
        ]);

        $this->assertSame(['posts', 'errors'], array_keys($page['props']));
        $this->assertSame(['default' => ['stats', 'chart'], 'slow' => ['audit']], $page['deferredProps']);
    }

    public function testDeferredPropIsResolvedByFollowUpPartialReload(): void
    {
        $page = $this->page($this->partial('stats,chart'), [
            'posts' => $this->neverCalled(),
            'stats' => Inertia::defer(fn () => 10),
            'chart' => Inertia::defer(fn () => [1, 2]),
        ]);

        $this->assertSame(['stats' => 10, 'chart' => [1, 2], 'errors' => []], $page['props']);
        $this->assertArrayNotHasKey('deferredProps', $page);
    }

    public function testDeferredMergePropAnnouncesMergeOnFullVisit(): void
    {
        $page = $this->page($this->inertia(), ['comments' => Inertia::defer(fn () => [])->merge()]);

        $this->assertSame(['default' => ['comments']], $page['deferredProps']);
        $this->assertSame(['comments'], $page['mergeProps']);
    }

    public function testMergeStrategiesAreAnnounced(): void
    {
        $page = $this->page($this->inertia(), [
            'posts' => Inertia::merge([1, 2])->matchOn('id'),
            'messages' => Inertia::merge([3])->prepend(),
            'settings' => Inertia::deepMerge(['a' => ['b' => 1]]),
            'feed' => Inertia::merge(['data' => [], 'meta' => []])->append('data', 'id')->prepend('meta'),
        ]);

        $this->assertSame([1, 2], $page['props']['posts']);
        $this->assertSame(['posts', 'feed.data'], $page['mergeProps']);
        $this->assertSame(['messages', 'feed.meta'], $page['prependProps']);
        $this->assertSame(['settings'], $page['deepMergeProps']);
        $this->assertSame(['posts.id', 'feed.data.id'], $page['matchPropsOn']);
    }

    public function testResetPropIsNotMerged(): void
    {
        $page = $this->page($this->partial('posts', headers: ['X-Inertia-Reset' => 'posts']), [
            'posts' => Inertia::merge([1]),
        ]);

        $this->assertSame([1], $page['props']['posts']);
        $this->assertArrayNotHasKey('mergeProps', $page);
    }

    public function testPartialReloadAnnouncesMergeOnlyForRequestedProps(): void
    {
        $page = $this->page($this->partial('posts'), [
            'posts' => Inertia::merge([1]),
            'comments' => Inertia::merge([2]),
        ]);

        $this->assertSame(['posts'], $page['mergeProps']);
    }

    public function testOncePropIsResolvedAndAnnounced(): void
    {
        $page = $this->page($this->inertia(), ['plans' => Inertia::once(fn () => ['basic'])]);

        $this->assertSame(['basic'], $page['props']['plans']);
        $this->assertSame(['plans' => ['prop' => 'plans', 'expiresAt' => null]], $page['onceProps']);
    }

    public function testOncePropAlreadyLoadedByClientIsSkippedButStillAnnounced(): void
    {
        $page = $this->page($this->inertia(['X-Inertia-Except-Once-Props' => 'plans']), [
            'plans' => Inertia::once($this->neverCalled()),
        ]);

        $this->assertArrayNotHasKey('plans', $page['props']);
        $this->assertSame(['plans' => ['prop' => 'plans', 'expiresAt' => null]], $page['onceProps']);
    }

    public function testFreshOncePropIsResolvedAgain(): void
    {
        $page = $this->page($this->inertia(['X-Inertia-Except-Once-Props' => 'plans']), [
            'plans' => Inertia::once(fn () => ['pro'])->fresh(),
        ]);

        $this->assertSame(['pro'], $page['props']['plans']);
    }

    public function testOncePropCustomKeyAndExpiry(): void
    {
        $before = (int) (microtime(true) * 1000);
        $page = $this->page($this->inertia(), ['plans' => Inertia::once(fn () => [])->as('billing-plans')->until(60)]);

        $meta = $page['onceProps']['billing-plans'];
        $this->assertSame('plans', $meta['prop']);
        $this->assertGreaterThanOrEqual($before + 60_000, $meta['expiresAt']);
        $this->assertLessThan($before + 65_000, $meta['expiresAt']);
    }

    public function testOncePropKnownUnderCustomKeyIsSkipped(): void
    {
        $page = $this->page($this->inertia(['X-Inertia-Except-Once-Props' => 'billing-plans']), [
            'plans' => Inertia::once($this->neverCalled())->as('billing-plans'),
        ]);

        $this->assertArrayNotHasKey('plans', $page['props']);
    }

    public function testDeferredOncePropAlreadyLoadedIsNotDeferredAgain(): void
    {
        $page = $this->page($this->inertia(['X-Inertia-Except-Once-Props' => 'stats']), [
            'stats' => Inertia::defer($this->neverCalled())->once(),
        ]);

        $this->assertArrayNotHasKey('deferredProps', $page);
        $this->assertSame(['stats' => ['prop' => 'stats', 'expiresAt' => null]], $page['onceProps']);
    }

    public function testSharedPropKeysAreAnnounced(): void
    {
        $inertia = $this->inertia()->share('auth.user', ['id' => 1])->share('appName', 'Larafony');

        $page = $this->page($inertia, ['posts' => []]);

        $this->assertSame(['auth', 'appName'], $page['sharedProps']);
        $this->assertSame(['user' => ['id' => 1]], $page['props']['auth']);
    }

    public function testDotNotationKeysAreNested(): void
    {
        $page = $this->page($this->inertia(), [
            'user' => ['name' => 'Ann'],
            'user.permissions' => ['edit'],
        ]);

        $this->assertSame(['name' => 'Ann', 'permissions' => ['edit']], $page['props']['user']);
    }

    public function testPartialReloadOfNestedPath(): void
    {
        $page = $this->page($this->partial('user.permissions'), [
            'user' => ['name' => 'Ann', 'permissions' => ['edit']],
            'posts' => [],
        ]);

        $this->assertSame(['user' => ['permissions' => ['edit']], 'errors' => []], $page['props']);
    }

    public function testPartialReloadExceptNestedPath(): void
    {
        $page = $this->page($this->partial(except: 'user.permissions'), [
            'user' => ['name' => 'Ann', 'permissions' => ['edit']],
        ]);

        $this->assertSame(['name' => 'Ann'], $page['props']['user']);
    }

    public function testNestedPropTypesUseFullPaths(): void
    {
        $page = $this->page($this->inertia(), [
            'dashboard' => [
                'stats' => Inertia::defer($this->neverCalled()),
                'feed' => Inertia::merge([1]),
            ],
        ]);

        $this->assertSame(['default' => ['dashboard.stats']], $page['deferredProps']);
        $this->assertSame(['dashboard.feed'], $page['mergeProps']);
        $this->assertSame(['feed' => [1]], $page['props']['dashboard']);
    }

    public function testClosureReturningPropTypeIsUnwrapped(): void
    {
        $page = $this->page($this->inertia(), ['posts' => fn () => Inertia::merge([1])]);

        $this->assertSame([1], $page['props']['posts']);
        $this->assertSame(['posts'], $page['mergeProps']);
    }

    public function testHistoryFlagsAreOnlySentWhenEnabled(): void
    {
        $this->assertArrayNotHasKey('encryptHistory', $this->page($this->inertia()->encryptHistory(false), []));

        $page = $this->page($this->inertia()->encryptHistory()->clearHistory(), []);

        $this->assertTrue($page['encryptHistory']);
        $this->assertTrue($page['clearHistory']);
    }
}
