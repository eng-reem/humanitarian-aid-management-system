<?php

namespace App\Modules\Core\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Thrown by Actions when a business rule blocks an operation.
 * The API answers 409 with a stable code; the web goes back with a flash error.
 */
class BusinessRuleException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, ?string $message = null)
    {
        parent::__construct($message ?? __('errors.'.$errorCode));
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => $this->getMessage(), 'code' => $this->errorCode], 409);
        }

        return back()->with('error', $this->getMessage());
    }
}
