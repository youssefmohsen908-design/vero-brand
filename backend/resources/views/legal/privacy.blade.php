@extends('layouts.app')
@section('title', __('messages.privacy').' · Vero')
@section('content')
@php($ar = app()->getLocale() === 'ar')
<section class="page-heading"><span class="eyebrow">Vero</span><h1>{{ __('messages.privacy') }}</h1></section>
<section class="section-wrap"><div class="form-card legal">
@if($ar)
  <h2>البيانات التي نجمعها</h2>
  <p>عند إنشاء حساب أو إتمام طلب نحفظ: الاسم، البريد الإلكتروني، رقم الهاتف، عنوان التوصيل، تفاصيل الطلبات، وصورة إيصال الدفع إن رفعتها. نحفظ أيضاً عنوان IP لأغراض الأمان فقط.</p>
  <h2>كيف نستخدمها</h2>
  <p>لتجهيز طلبك وتوصيله، والتواصل معك بشأنه، والرد على الشكاوى، وحماية الموقع من الاستخدام الضار. لا نبيع بياناتك ولا نشاركها مع جهات إعلانية.</p>
  <h2>الحماية</h2>
  <p>كلمات المرور تُخزَّن مشفّرة بطريقة لا يمكن عكسها، والإيصالات تُحفظ في مخزن خاص لا يراه إلا الموظفون المصرّح لهم، والاتصال بالموقع مشفّر عبر HTTPS.</p>
  <h2>ملفات تعريف الارتباط (Cookies)</h2>
  <p>نستخدم ملفات ضرورية فقط: جلسة الدخول، وحماية النماذج، وسلة الطلب، وتفضيل اللغة والمظهر. لا نستخدم ملفات تتبّع إعلانية.</p>
  <h2>حقوقك</h2>
  <p>يمكنك تعديل بياناتك أو حذف حسابك من صفحة «حسابي». سجلات الطلبات المالية قد نحتفظ بها دون ربطها بحسابك. للاستفسار تواصل معنا من صفحة «تواصل معنا».</p>
@else
  <h2>Data we collect</h2>
  <p>When you create an account or place an order we store your name, email, phone number, delivery address, order details and, if you upload one, your payment receipt. We also keep your IP address for security purposes only.</p>
  <h2>How we use it</h2>
  <p>To prepare and deliver your order, contact you about it, answer complaints and protect the site from abuse. We do not sell your data or share it with advertisers.</p>
  <h2>Protection</h2>
  <p>Passwords are stored as one-way hashes, receipts are kept in private storage visible only to authorised staff, and the site is served over HTTPS.</p>
  <h2>Cookies</h2>
  <p>We use essential cookies only: your sign-in session, form protection, your cart, and language/theme preference. No advertising or tracking cookies.</p>
  <h2>Your rights</h2>
  <p>You can edit your details or delete your account from "My account". Financial order records may be kept without a link to your account. Contact us through the Contact page with any request.</p>
@endif
</div></section>
@endsection
