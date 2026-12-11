<?php
namespace App\Http\Controllers;
use Illuminate\Http\RedirectResponse;
class LanguageController extends Controller {
 public function switch(string $locale): RedirectResponse {
  abort_unless(in_array($locale,['en','ar'],true),404);
  session(['locale'=>$locale]); app()->setLocale($locale);
  return back();
 }
}
