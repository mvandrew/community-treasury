<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@yield('title')</title>
        <style>
            :root { color-scheme: light dark; }
            body { margin: 0; font: 1rem/1.5 system-ui, sans-serif; }
            main { max-width: 34rem; margin: 12vh auto 0; padding: 1.5rem; }
            h1 { font-size: 1.5rem; }
        </style>
    </head>
    <body>
        <main>
            <p>@yield('code')</p>
            <h1>@yield('message')</h1>
            <a href="{{ route('home') }}">На главную</a>
        </main>
    </body>
</html>
