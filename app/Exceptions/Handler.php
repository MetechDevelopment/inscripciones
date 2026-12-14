<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var array
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    public function render($request, Throwable $e): Response
    {
        $response = parent::render($request, $e);

        if ($request->isMethod('POST') && $request->is('api/v1/registration', 'api/v1/login', 'api/v1/verify/*')) {
            if ($e instanceof ValidationException && $request->is('api/v1/registration')) {
                return $this->invalidJson($request, $e);
            }

            return response()->json('KO', $response->getStatusCode(), $response->headers->all())
                ->header('Content-Type', 'application/json');
        }

        return $response;
    }

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (Throwable $e) {
            //
        });
    }
}
