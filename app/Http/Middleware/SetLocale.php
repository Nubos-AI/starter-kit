<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Localization\SupportedLocales;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function __construct(private readonly SupportedLocales $locales) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale($this->resolve($request));

        return $next($request);
    }

    private function resolve(Request $request): string
    {
        if (!$request->hasSession()) {
            return $this->browserLocale($request);
        }

        $user = $request->user();

        if ($user instanceof User && $this->locales->isSupported($user->locale)) {
            return (string) $user->locale;
        }

        $sessionLocale = $request->session()->get('locale');

        if ($this->locales->isSupported($sessionLocale)) {
            return (string) $sessionLocale;
        }

        return $this->browserLocale($request);
    }

    private function browserLocale(Request $request): string
    {
        $default = $this->locales->default();

        return $request->getPreferredLanguage([$default, ...array_diff($this->locales->all(), [$default])]) ?? $default;
    }
}
