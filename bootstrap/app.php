<?php

use App\Http\Middleware\EnsureUserRole;
use App\Http\Middleware\ForceJsonResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [ForceJsonResponse::class]);
        $middleware->alias(['role' => EnsureUserRole::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isApi = fn (Request $request) => $request->is('api/*') || $request->expectsJson();
        $json = fn (string $message, int $status, array $extra = []) => response()->json(['success' => false, 'message' => $message, ...$extra], $status);

        $exceptions->render(function (ValidationException $e, Request $request) use ($isApi, $json) {
            if ($isApi($request)) {
                return $json('Data yang dikirim tidak valid.', 422, ['errors' => $e->errors()]);
            }
        });
        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isApi, $json) {
            if ($isApi($request)) {
                return $json('Belum login atau token tidak valid.', 401);
            }
        });
        $exceptions->render(function (NotFoundHttpException $e, Request $request) use ($isApi, $json) {
            if ($isApi($request)) {
                return $json('Data tidak ditemukan.', 404);
            }
        });
        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) use ($isApi, $json) {
            if ($isApi($request)) {
                return $json('Method HTTP tidak didukung untuk endpoint ini.', 405);
            }
        });
        $exceptions->render(function (TooManyRequestsHttpException $e, Request $request) use ($isApi, $json) {
            if ($isApi($request)) {
                return $json('Terlalu banyak percobaan. Coba lagi beberapa saat.', 429);
            }
        });
        // abort(403, '...') dan error HTTP lain tetap memakai format { success, message }
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($isApi, $json) {
            if ($isApi($request)) {
                $code = $e->getStatusCode();
                $default = $code === 403 ? 'Akses ditolak.' : 'Terjadi kesalahan pada permintaan.';

                return $json($e->getMessage() ?: $default, $code);
            }
        });
    })->create();
