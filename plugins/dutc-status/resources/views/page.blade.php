{{-- The status page. It holds no data: that comes from /api/status once the PIN is right. --}}
<!doctype html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="{{ $scheme === 'auto' ? 'dark light' : $scheme }}">
<meta name="theme-color" content="{{ $colour ?? ($scheme === 'light' ? '#fbf7fc' : '#131020') }}">
<title>{{ $title }}</title>
@if ($icon)
<link rel="icon" href="{{ $icon }}">
@endif
<link rel="stylesheet" href="{{ $base }}/app.css">
@if ($scheme !== 'dark')
<link rel="stylesheet" href="{{ $base }}/light.css" media="{{ $scheme === 'light' ? 'all' : '(prefers-color-scheme: light)' }}">
@endif
<link rel="stylesheet" href="{{ $base }}/theme.css">
@if ($feed)
<link rel="alternate" type="application/rss+xml" title="{{ $title }}" href="{{ $base }}/feed.xml">
@endif
</head>
<body data-base="{{ $base }}">
<main id="lock" hidden>
  <form id="pin-form" autocomplete="on">
    @if ($logo)<img class="logo" src="{{ $logo }}" alt="">@else<span class="mark" aria-hidden="true"></span>@endif
    <h1 class="sr">{{ $title }}</h1>
    <p id="lock-text">Enter the PIN.</p>
    <label class="sr" for="pin">PIN</label>
    <input id="pin" name="pin" type="password" inputmode="numeric" pattern="[0-9]*" maxlength="12" autocomplete="current-password" required aria-describedby="pin-error">
    <button type="submit">Unlock</button>
    <p id="pin-error" role="alert"></p>
  </form>
</main>

<div id="page" hidden>
  <header>
    @if ($logo)<img class="logo" src="{{ $logo }}" alt="">@else<span class="mark" aria-hidden="true"></span>@endif
    <h1>{{ $title }}</h1>
    <p id="updated" aria-live="off"></p>
  </header>
  <p id="intro" hidden></p>
  <section id="summary" aria-live="polite"></section>
  <main id="content"></main>
  <footer>
    <p id="own-footer" hidden></p>
  </footer>
</div>
<div id="tip" role="tooltip" hidden></div>
<noscript><p class="noscript">This page needs JavaScript.</p></noscript>
<script src="{{ $base }}/app.js" defer></script>
</body>
</html>
