<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<Throwable>>
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
        'code',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e): void {
            //
        });

        $this->respondUsing(function (Response $response, Throwable $e, Request $request): Response {
            if ($request->is('api/*')) {
                if ($e instanceof ValidationException) {
                    return $this->invalidJson($request, $e);
                }

                $status = $response->getStatusCode();
                $body = in_array($status, [429, 503], true) ? 'KO' : [
                    'message' => match ($status) {
                        401 => 'No autenticado o sin permisos para esta operación.',
                        403 => 'No tienes permiso para realizar esta operación.',
                        404 => 'Recurso no encontrado.',
                        422 => 'Los datos enviados no son válidos.',
                        default => $status >= 500 ? 'No se ha podido completar la operación.' : (Response::$statusTexts[$status] ?? 'Error en la solicitud.'),
                    },
                ];

                return response()->json($body, $status, $response->headers->all())
                    ->header('Content-Type', 'application/json');
            }

            return $response;
        });
    }
}
