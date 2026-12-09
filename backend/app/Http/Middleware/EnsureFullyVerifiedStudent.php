<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureFullyVerifiedStudent
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_if($user === null, 401);

        abort_unless(
            $user->hasVerifiedEmail(),
            403,
            'Verify your WMSU email address before messaging, listing, or transacting.',
        );

        abort_unless(
            $user->isVerifiedForCurrentAcademicYear(),
            403,
            'Your COR must be approved for the current academic year before messaging, listing, or transacting.',
        );

        return $next($request);
    }
}
