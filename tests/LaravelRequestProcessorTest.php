<?php

declare(strict_types=1);

namespace XInfra\Laravel\Tests;

use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use XInfra\Event;
use XInfra\Laravel\LaravelRequestProcessor;
use XInfra\Level;

final class LaravelRequestProcessorTest extends TestCase
{
    public function testNothingOutsideOfHttpRequests(): void
    {
        $processor = new LaravelRequestProcessor(static fn(): ?Request => null, $this->getApp()->make(AuthFactory::class), ['*']);

        $event = $processor->process(new Event(Level::Error, 'Job failed'));

        self::assertNotNull($event);
        self::assertNull($event->request);
        self::assertNull($event->ip);
        self::assertNull($event->user);
    }

    public function testExistingFieldsAreKept(): void
    {
        $request = Request::create('https://shop.example.com/cart', 'POST');
        $processor = new LaravelRequestProcessor(static fn(): Request => $request, null);
        $event = new Event(Level::Error, 'Failed');
        $event->request = ['url' => 'https://other.example.com', 'method' => 'GET'];

        $processed = $processor->process($event);

        self::assertNotNull($processed);
        self::assertSame(['url' => 'https://other.example.com', 'method' => 'GET'], $processed->request);
        self::assertSame('127.0.0.1', $processed->ip);
    }

    public function testRequestIdTag(): void
    {
        $request = Request::create('https://shop.example.com/cart', 'POST', server: ['HTTP_X_REQUEST_ID' => '0f6c2a7e9b1d4c3a8e5f7b2d1c9a4e6f']);
        $processor = new LaravelRequestProcessor(static fn(): Request => $request, null);

        $processed = $processor->process(new Event(Level::Error, 'Failed'));

        self::assertNotNull($processed);
        self::assertSame(['request_id' => '0f6c2a7e9b1d4c3a8e5f7b2d1c9a4e6f'], $processed->tags);
    }

    public function testExistingRequestIdTagIsKept(): void
    {
        $request = Request::create('https://shop.example.com/cart', server: ['HTTP_X_REQUEST_ID' => '0f6c2a7e9b1d4c3a8e5f7b2d1c9a4e6f']);
        $processor = new LaravelRequestProcessor(static fn(): Request => $request, null);
        $event = new Event(Level::Error, 'Failed');
        $event->tags = ['tenant' => '7', 'request_id' => 'own-request-id'];

        $processed = $processor->process($event);

        self::assertNotNull($processed);
        self::assertSame(['tenant' => '7', 'request_id' => 'own-request-id'], $processed->tags);
    }

    #[DataProvider('invalidRequestIds')]
    public function testInvalidRequestIdIsSkipped(string $requestId): void
    {
        $request = Request::create('https://shop.example.com/cart', server: ['HTTP_X_REQUEST_ID' => $requestId]);
        $processor = new LaravelRequestProcessor(static fn(): Request => $request, null);

        $processed = $processor->process(new Event(Level::Error, 'Failed'));

        self::assertNotNull($processed);
        self::assertSame([], $processed->tags);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidRequestIds(): iterable
    {
        yield 'empty' => [''];
        yield 'too short' => ['abc123'];
        yield 'too long' => [str_repeat('a', 129)];
        yield 'free text' => ['hello world, drop table'];
    }
}
