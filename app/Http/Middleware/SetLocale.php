<?php

namespace App\Http\Middleware;

use App\Support\LocalizedText;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->session()->get('ohon_locale', 'ar');
        $choice = $request->query('lang');
        if ($request->isMethod('GET') && in_array($choice, ['ar', 'en'], true)) {
            $locale = $choice;
            $request->session()->put('ohon_locale', $locale);
        }
        $locale = $locale === 'en' ? 'en' : 'ar';
        $request->attributes->set('ohon_language', $locale);
        app()->setLocale($locale);

        // Translate presentation copies of validation messages. Keep the session payload in its original language.
        $original = $request->session()->get('errors');
        if (app()->isLocale('en') && $original instanceof ViewErrorBag) {
            $translated = new ViewErrorBag;
            foreach ($original->getBags() as $key => $bag) {
                $translated->put($key, new \Illuminate\Support\MessageBag(array_map(
                    fn ($messages) => array_map([LocalizedText::class, 'display'], $messages), $bag->getMessages(),
                )));
            }
            \Illuminate\Support\Facades\View::share('errors', $translated);
        }
        $response = $next($request);
        if ($response instanceof JsonResponse && $response->getStatusCode() >= 400 && app()->isLocale('en')) {
            $body = $response->getData(true);
            if (is_array($body)) {
                if (is_string($body['message'] ?? null)) {
                    $body['message'] = LocalizedText::display($body['message']);
                }
                if (is_array($body['errors'] ?? null)) {
                    $body['errors'] = array_map(fn ($messages) => array_map([LocalizedText::class, 'display'], (array) $messages), $body['errors']);
                }
                $response->setData($body);
            }
        }
        $response->headers->set('Content-Language', app()->getLocale());

        return $response;
    }
}
