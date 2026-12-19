<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\Exceptions\DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Builds RFC 7807 problem details responses:
 *   { "type", "title", "status", "detail", "instance", ...extensions }
 */
final class Problem
{
    public static function fromThrowable(Throwable $e, Request $request): JsonResponse
    {
        [$status, $type, $title, $detail, $extra] = match (true) {
            $e instanceof ValidationException => [422, 'validation-failed', 'The given data was invalid', $e->getMessage(), ['errors' => $e->errors()]],
            $e instanceof AuthenticationException => [401, 'unauthenticated', 'Unauthenticated', 'Send a valid Bearer token.', []],
            $e instanceof AuthorizationException => [403, 'forbidden', 'Forbidden', 'Your role does not allow this action.', []],
            $e instanceof ModelNotFoundException => [404, 'not-found', 'Not found', 'The requested resource does not exist.', []],
            $e instanceof DomainException => [$e->status(), $e->type(), $e->title(), $e->getMessage(), []],
            $e instanceof HttpExceptionInterface => self::fromHttp($e),
            default => [500, 'server-error', 'Server error', config('app.debug') ? $e->getMessage() : 'Something went wrong.', []],
        };

        return self::make($status, $type, $title, $detail, $request, $extra);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public static function make(int $status, string $type, string $title, string $detail, Request $request, array $extra = []): JsonResponse
    {
        return new JsonResponse(
            ['type' => 'urn:ledgerly:problem:'.$type, 'title' => $title, 'status' => $status, 'detail' => $detail, 'instance' => '/'.ltrim($request->path(), '/'), ...$extra],
            $status,
            ['Content-Type' => 'application/problem+json'],
        );
    }

    /** @return array{int, string, string, string, array<string, mixed>} */
    private static function fromHttp(HttpExceptionInterface $e): array
    {
        $status = $e->getStatusCode();
        $title = Response::$statusTexts[$status] ?? 'Error';

        return match ($status) {
            403 => [403, 'forbidden', 'Forbidden', 'Your role does not allow this action.', []],
            404 => [404, 'not-found', 'Not found', 'The requested resource does not exist.', []],
            default => [$status, strtolower(str_replace(' ', '-', $title)), $title, $e->getMessage() ?: $title, []],
        };
    }
}
