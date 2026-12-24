<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Service Unavailable') }}</title>
    <style>body{font:1.1rem/1.5 system-ui,sans-serif;max-width:34rem;margin:15vh auto;padding:0 1.5rem;color:#111;background:#f4f5f6}a{color:#0e7490}</style>
</head>
<body>
    <h1>{{ __('The editor is closed for now') }}</h1>
    <p>{{ __('The program is being updated, or its last update did not succeed. The administrator finds the reason in the log.') }}</p>
    <p><a href="/">{{ __('Start page') }}</a></p>
</body>
</html>
