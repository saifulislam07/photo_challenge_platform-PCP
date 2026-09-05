<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"  @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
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
        <style>
            html {
                background-color: oklch(1 0 0);
            }

            html.dark {
                background-color: oklch(0.145 0 0);
            }
        </style>

        {{-- The favicon an admin set on Settings -> General, when there is
             one. The starter kit's static files are the fallback, so an
             install that has never uploaded one still has an icon rather than
             a browser default. Browsers cache favicons hard: a change here
             usually needs a shift-reload before it shows. --}}
        @if ($favicon = config('admin-kit.brand.favicon'))
            <link rel="icon" href="{{ asset($favicon) }}">
            <link rel="apple-touch-icon" href="{{ asset($favicon) }}">
        @else
            <link rel="icon" href="/favicon.ico" sizes="any">
            <link rel="icon" href="/favicon.svg" type="image/svg+xml">
            <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        @endif

        {{-- Share preview. Rendered here rather than from Vue because the
             crawlers that read these do not run JavaScript -- a page that sets
             its tags after mounting shares as a blank card. Controllers supply
             the `og` prop (App\Support\OpenGraph); pages without one print
             nothing. --}}
        @include('partials.open-graph', ['og' => $page['props']['og'] ?? null])

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        <x-inertia::head>
            {{-- The Vue page sets this again on mount, but a crawler never
                 gets that far -- without the server-rendered version every
                 page a search engine indexes is titled with the app name. --}}
            <title>
                @if (filled($page['props']['og']['title'] ?? null))
                    {{ $page['props']['og']['title'] }} &middot; {{ config('app.name', 'Laravel') }}
                @else
                    {{ config('app.name', 'Laravel') }}
                @endif
            </title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />

        {{-- GA4, the Search Console verification tag, and the Messenger/WhatsApp
             widgets from the admin panel's Integrations settings (Phase 6).
             Renders nothing until an admin actually configures one. Placed at
             the end of body, the single spot that's valid for the scripts and
             widgets together; browsers reparent the verification <meta> into
             <head> per the HTML parsing spec, same as it does for every other
             site that pastes a tag-manager snippet here. --}}
        <x-admin::tracking-scripts />
    </body>
</html>
