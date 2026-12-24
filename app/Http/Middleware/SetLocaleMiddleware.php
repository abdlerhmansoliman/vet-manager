<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetLocaleMiddleware
{
    /**
     * Supported application locales.
     *
     * @var list<string>
     */
    public const SUPPORTED_LOCALES = ['en', 'ar'];

    /**
     * Persistent cookie name storing the user's chosen UI locale.
     */
    public const COOKIE_NAME = 'vetmanager_locale';

    /**
     * Cookie lifetime in minutes (1 year).
     */
    private const COOKIE_LIFETIME_MINUTES = 60 * 24 * 365;

    /**
     * Default fallback locale.
     */
    public const DEFAULT_LOCALE = 'en';

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $persistCookie = false;
        $locale = $this->determineLocale($request, $persistCookie);

        App::setLocale($locale);

        $response = $next($request);

        $response->headers->set('Content-Language', $locale);

        if ($persistCookie && ! $request->is('api/*')) {
            $response->headers->setCookie(
                cookie(
                    self::COOKIE_NAME,
                    $locale,
                    self::COOKIE_LIFETIME_MINUTES,
                    '/',
                    null,
                    null,
                    false,
                    false,
                    'lax'
                )
            );
        }

        return $response;
    }

    /**
     * Determine preferred locale from query parameter, session, persistent cookie, or Accept-Language header.
     */
    private function determineLocale(Request $request, bool &$persistCookie): string
    {
        // 1. Explicit query parameter override
        $explicit = $request->query('lang') ?? $request->query('locale');
        if (is_string($explicit) && in_array(strtolower($explicit), self::SUPPORTED_LOCALES, true)) {
            $lang = strtolower($explicit);
            if ($request->hasSession()) {
                $request->session()->put('locale', $lang);
            }
            $persistCookie = true;

            return $lang;
        }

        // 2. Session locale preference
        if ($request->hasSession() && $request->session()->has('locale')) {
            $sessionLocale = (string) $request->session()->get('locale');
            if (in_array($sessionLocale, self::SUPPORTED_LOCALES, true)) {
                if ($request->cookie(self::COOKIE_NAME) !== $sessionLocale) {
                    $persistCookie = true;
                }

                return $sessionLocale;
            }
        }

        // 3. Persistent browser cookie preference (survives session expiry & logout)
        $cookieLocale = $request->cookie(self::COOKIE_NAME);
        if (is_string($cookieLocale) && in_array($cookieLocale, self::SUPPORTED_LOCALES, true)) {
            if ($request->hasSession()) {
                $request->session()->put('locale', $cookieLocale);
            }

            return $cookieLocale;
        }

        // 4. Accept-Language header
        $header = $request->header('Accept-Language');
        if ($header !== null && $header !== '') {
            $parsed = $this->parseAcceptLanguage($header);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        return self::DEFAULT_LOCALE;
    }

    /**
     * Parse primary language from Accept-Language header (e.g. "ar-EG,ar;q=0.9,en;q=0.8").
     */
    private function parseAcceptLanguage(string $header): ?string
    {
        $languages = explode(',', $header);

        foreach ($languages as $part) {
            $langCode = trim(explode(';', $part)[0]);
            $primary = strtolower(explode('-', $langCode)[0]);

            if (in_array($primary, self::SUPPORTED_LOCALES, true)) {
                return $primary;
            }
        }

        return null;
    }
}
