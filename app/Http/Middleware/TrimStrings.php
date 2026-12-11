<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Foundation\Http\Middleware\TrimStrings as Middleware;

class TrimStrings extends Middleware
{
    /**
     * The names of the attributes that should not be trimmed.
     *
     * @var array
     */
    protected $except = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    protected array $coordinates = ['longitude', 'latitude'];

    public function handle($request, Closure $next)
    {
        foreach ($this->coordinates as $header) {
            if ($request->headers->has($header)) {
                $request->headers->set($header, trim((string) $request->header($header), " \"'"));
            }
        }

        return parent::handle($request, $next);
    }

    protected function transform($key, $value)
    {
        if (in_array($key, $this->coordinates, true) && is_string($value)) {
            return trim($value, " \"'");
        }

        return parent::transform($key, $value);
    }
}
