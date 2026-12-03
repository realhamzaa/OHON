<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} - OHON</title>
    <style>
        body { margin: 0; font-family: Tahoma, "Segoe UI", sans-serif; background: #f8fafc; color: #0f172a; display: grid; min-height: 100vh; place-items: center; }
        .box { max-width: 28rem; margin: 1rem; padding: 2rem; background: #fff; border: 1px solid #e2e8f0; border-radius: 1rem; text-align: center; }
        .code { font-size: 3rem; font-weight: 800; color: #065f46; }
        a { display: inline-block; margin-top: 1rem; padding: .6rem 1.2rem; background: #065f46; color: #fff; border-radius: .5rem; text-decoration: none; }
    </style>
</head>
<body>
    <div class="box">
        <div class="code">{{ $code }}</div>
        <h1>{{ $title }}</h1>
        <p>{{ $message }}</p>
        <a href="{{ url('/') }}">العودة إلى الصفحة الرئيسية</a>
    </div>
</body>
</html>
