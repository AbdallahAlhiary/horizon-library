<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script nonce="{{ Vite::cspNonce() }}">
            (function() {
                // Libraries that add <style> elements at runtime (toasts, dialog scroll locks)
                // get this page's nonce, so the policy can stay free of 'unsafe-inline'.
                // Markup injected into the page still cannot add styles or scripts.
                const nonce = document.currentScript.nonce;
                window.__webpack_nonce__ = nonce;
                const createElement = document.createElement.bind(document);
                document.createElement = function (tag, options) {
                    const element = createElement(tag, options);
                    if (String(tag).toLowerCase() === 'style') {
                        element.setAttribute('nonce', nonce);
                    }
                    return element;
                };

                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style nonce="{{ Vite::cspNonce() }}">
            html {
                background-color: #f3f4f9;
            }

            html.dark {
                background-color: #0f1220;
            }
        </style>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <meta name="color-scheme" content="light dark">
        <meta name="description" content="A working library circulation system: lending, renewals, a fair holds queue and fines.">

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
