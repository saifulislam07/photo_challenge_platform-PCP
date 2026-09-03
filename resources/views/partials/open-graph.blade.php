{{--
    Open Graph and Twitter Card tags for the current Inertia page.

    $og is the array from App\Support\OpenGraph::toArray(), or null on pages
    that do not set one -- most of them, since only the public pages are worth
    sharing.
--}}
@if (is_array($og ?? null))
    <meta property="og:type" content="{{ $og['type'] ?? 'website' }}">
    <meta property="og:site_name" content="{{ $og['site_name'] ?? config('app.name') }}">
    <meta property="og:title" content="{{ $og['title'] ?? '' }}">
    <meta property="og:url" content="{{ $og['url'] ?? url()->current() }}">

    @if (filled($og['description'] ?? null))
        <meta name="description" content="{{ $og['description'] }}">
        <meta property="og:description" content="{{ $og['description'] }}">
    @endif

    @if (filled($og['image'] ?? null))
        <meta property="og:image" content="{{ $og['image'] }}">
        {{-- summary_large_image only renders as a big card when there is an
             image to put in it; without one Twitter falls back to a broken
             layout rather than the small card. --}}
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:image" content="{{ $og['image'] }}">
    @else
        <meta name="twitter:card" content="summary">
    @endif

    <meta name="twitter:title" content="{{ $og['title'] ?? '' }}">

    @if (filled($og['description'] ?? null))
        <meta name="twitter:description" content="{{ $og['description'] }}">
    @endif
@endif
