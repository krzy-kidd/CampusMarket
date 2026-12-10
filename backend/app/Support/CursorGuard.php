<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/**
 * Rejects malformed pagination cursors with a validation error instead of
 * letting Laravel's Cursor::parameter() throw an UnexpectedValueException
 * (HTTP 500) when a crafted cursor is missing expected parameters.
 */
final class CursorGuard
{
    /**
     * @param  list<string>  $requiredParameters
     */
    public static function ensureValid(?string $cursor, array $requiredParameters): void
    {
        if ($cursor === null || $cursor === '') {
            return;
        }

        $parameters = json_decode(base64_decode(str_replace(['-', '_'], ['+', '/'], $cursor)), true);

        if (! is_array($parameters) || ! array_key_exists('_pointsToNextItems', $parameters)) {
            throw ValidationException::withMessages([
                'cursor' => ['The pagination cursor is invalid.'],
            ]);
        }

        foreach ($requiredParameters as $parameter) {
            if (! array_key_exists($parameter, $parameters) || $parameters[$parameter] === null || $parameters[$parameter] === '') {
                throw ValidationException::withMessages([
                    'cursor' => ['The pagination cursor is invalid.'],
                ]);
            }
        }
    }
}
