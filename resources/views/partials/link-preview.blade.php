{{--
    Link previews. Crawlers run no JavaScript, so these tags are here and not in
    Vue. They are the same on every page: a shared invite link must not reveal
    the affair. og:url only on the landing page, because some services open the
    og:url instead of the shared link. Public pages (D-109) describe themselves.
--}}
@php($meta = $publicMeta ?? null)
<meta property="og:type" content="website">
<meta property="og:site_name" content="{{ config('app.name') }}">
<meta property="og:locale" content="de_CH">
<meta property="og:title" content="{{ $meta['title'] ?? __('meta.title') }}">
<meta property="og:description" content="{{ $meta['description'] ?? __('meta.description') }}">
<meta property="og:image" content="{{ asset('og-image.png') }}">
<meta property="og:image:type" content="image/png">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="{{ __('meta.image_alt') }}">
<meta name="twitter:card" content="summary_large_image">
@if ($meta)
    <meta name="description" content="{{ $meta['description'] }}">
    <meta property="og:url" content="{{ $meta['url'] }}">
    <link rel="canonical" href="{{ $meta['url'] }}">
@elseif ($landingPage)
    <meta name="description" content="{{ __('meta.description') }}">
    <meta property="og:url" content="{{ route('home') }}">
    <link rel="canonical" href="{{ route('home') }}">
@endif
