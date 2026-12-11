<?php
namespace App\Http\Middleware;
use Closure; use Illuminate\Http\Request; use Symfony\Component\HttpFoundation\Response;
class SetLocale {
 public function handle(Request $request, Closure $next): Response {
  $locale=session('locale',config('app.locale','en'));
  $locale=in_array($locale,['en','ar'],true)?$locale:'en';
  app()->setLocale($locale);
  \Illuminate\Support\Carbon::setLocale($locale); // dates ("3 hours ago", day names) follow the language too
  return $next($request);
 }
}
