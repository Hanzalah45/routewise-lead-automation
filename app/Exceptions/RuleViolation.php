<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A business rule said no ("a workspace needs one owner", "already a member"). Actions throw it; it renders itself as a redirect
 * back with the message, or as a 422 for API callers, so controllers never need try/catch for expected refusals.
 */
class RuleViolation extends RuntimeException
{
    protected function __construct(string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }

    public static function because(string $message): self
    {
        return new self($message);
    }

    /** The refusal belongs to one form field, so it shows next to it and keeps the typed input. */
    public static function onField(string $field, string $message): self
    {
        return new self($message, $field);
    }

    public function report(): bool
    {
        return false;   // expected outcome, not an error worth alerting on
    }

    public function render(Request $request): RedirectResponse|JsonResponse
    {
        if ($request->attributes->get('api')) {
            $limit = $this instanceof LimitReached;

            return \App\Http\Api\ApiError::response($limit ? 402 : 422, $limit ? 'limit_reached' : 'refused', $this->getMessage(), $this->field ? [$this->field => [$this->getMessage()]] : []);
        }
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage()], 422);
        }

        return $this->field
            ? back()->withInput()->withErrors([$this->field => $this->getMessage()])
            : back()->with('error', $this->getMessage());
    }
}
