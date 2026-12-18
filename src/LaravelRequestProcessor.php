<?php

declare(strict_types=1);

namespace XInfra\Laravel;

use Closure;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;
use Throwable;
use XInfra\Event;
use XInfra\EventProcessor;

/**
 * Adds the current HTTP request and the logged in user to the event, and the X-Request-Id
 * header as the "request_id" tag. Fields and tags that are already set are kept.
 */
final class LaravelRequestProcessor implements EventProcessor
{
    /** Request ids are kept only if they look like an id, not like free text. */
    private const string REQUEST_ID_PATTERN = '/^[A-Za-z0-9._-]{8,128}$/';

    /**
     * @param Closure(): ?Request $requestResolver Returns null outside of HTTP requests (queue, commands)
     * @param list<string> $ignorePaths Request::is() patterns
     */
    public function __construct(
        private readonly Closure $requestResolver,
        private readonly ?AuthFactory $auth,
        private readonly array $ignorePaths = [],
    ) {}

    public function process(Event $event): ?Event
    {
        $request = ($this->requestResolver)();

        if ($request === null) {
            return $event;
        }

        if (count($this->ignorePaths) > 0 && $request->is(...$this->ignorePaths)) {
            return null;
        }

        $event->request ??= [
            'url' => $request->fullUrl(),
            'method' => $request->method(),
        ];
        $event->ip ??= $request->ip();
        $event->userAgent ??= $request->userAgent();
        $event->user ??= $this->getUser();

        $requestId = self::getRequestId($request);

        if ($requestId !== null) {
            $event->tags['request_id'] ??= $requestId;
        }

        return $event;
    }

    /**
     * The X-Request-Id header, set e.g. by nginx ($request_id). The same id is in the access log,
     * so xInfra can link the access log line to the events of the request.
     */
    private static function getRequestId(Request $request): ?string
    {
        $requestId = $request->headers->get('X-Request-Id');

        if ($requestId === null) {
            return null;
        }

        $requestId = trim($requestId);

        return preg_match(self::REQUEST_ID_PATTERN, $requestId) === 1 ? $requestId : null;
    }

    /**
     * @return array{id: string}|null
     */
    private function getUser(): ?array
    {
        if ($this->auth === null) {
            return null;
        }

        try {
            $guard = $this->auth->guard();

            // Only a user that is already loaded. Loading it here could query the database
            // while logging a database error.
            if (!$guard->hasUser()) {
                return null;
            }

            $id = $guard->id();
        } catch (Throwable) {
            return null;
        }

        return is_int($id) || is_string($id) ? ['id' => (string) $id] : null;
    }
}
