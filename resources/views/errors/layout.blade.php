<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('en') ? 'ltr' : 'rtl' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} - OHON</title>
    <style>
        body { margin: 0; font-family: Tahoma, "Segoe UI", sans-serif; background: #f3f7f4; color: #142923; display: grid; min-height: 100vh; place-items: center; }
        .box { max-width: 28rem; margin: 1rem; padding: 2rem; background: #fff; border: 1px solid #dce7e0; border-radius: .75rem; text-align: center; box-shadow: 0 8px 28px #183a2b0a; }
        .code { font-size: 3rem; font-weight: 800; color: #14664d; }
        a { display: inline-block; margin-top: 1rem; padding: .6rem 1.2rem; background: #14664d; color: #fff; border-radius: .52rem; text-decoration: none; }
        a:focus-visible { outline: 2px solid #168260; outline-offset: 3px; }
    </style>
</head>
<body>
    <div class="box">
        <div class="code">{{ $code }}</div>
        <h1>{{ $title }}</h1>
        <p>{{ $message }}</p>
        <a href="{{ url('/') }}">{{ \App\Support\LocalizedText::display('العودة إلى الصفحة الرئيسية') }}</a>
    </div>
</body>
</html>
