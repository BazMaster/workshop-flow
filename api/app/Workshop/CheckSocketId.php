<?php

declare(strict_types=1);

namespace App\Workshop;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The library that signs channels throws an error for a wrong socket id. A wrong request is not an error of the server.
 */
final class CheckSocketId
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $request->validate([
            'socket_id' => ['bail', 'required', 'string', 'regex:/\A\d+\.\d+\z/'],
            'channel_name' => ['required', 'string'],
        ]);

        return $next($request);
    }
}
