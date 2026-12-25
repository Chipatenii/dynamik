{{-- BRAND_UI.md section 7: the primary lockup top left on white, with the date, subject and text aligned to its left edge. Footer from CONTENT.md section 10. --}}
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <title>{{ $title }}</title>
        <style>
            :root { {{ App\Support\PdfDocument::brandColours() }} }
            @font-face { font-family: 'open sans'; font-weight: 400; src: url('file://{{ resource_path('fonts/open-sans-400.ttf') }}') format('truetype'); }
            @font-face { font-family: 'open sans'; font-weight: 700; src: url('file://{{ resource_path('fonts/open-sans-700.ttf') }}') format('truetype'); }
            @page { margin: 56px 56px 152px; }
            body { margin: 0; font-family: 'open sans'; font-size: 14px; line-height: 1.2; color: var(--color-ink); }
            /* The master is square with white space round the artwork. This shows the artwork at 222 px wide, uncropped. */
            .logo { position: relative; width: 224px; height: 68px; overflow: hidden; margin-bottom: 32px; }
            .logo img { position: absolute; width: 307px; height: 307px; left: -42px; top: -117px; }
            h1 { font-size: 24px; line-height: 1.3; font-weight: 700; margin: 8px 0 24px; }
            p { margin: 0 0 16px; }
            table { width: 100%; border-collapse: collapse; margin-bottom: 24px; }
            th, td { text-align: left; vertical-align: top; padding: 8px 8px 8px 0; border-bottom: 1px solid var(--color-border); }
            th { font-weight: 700; }
            tr { page-break-inside: avoid; }
            .facts th { width: 200px; }
            .number { text-align: right; white-space: nowrap; padding-right: 0; padding-left: 8px; }
            footer { position: fixed; bottom: -112px; left: 0; right: 0; height: 84px; border-top: 1px solid var(--color-border); padding-top: 12px; color: var(--color-ink-muted); }
        </style>
    </head>
    <body>
        <footer>
            {{ __('company.description') }}<br>
            {{ __('company.address') }}<br>
            {{ __('company.phones') }}<br>
            {{ __('company.email') }}
        </footer>
        <div class="logo"><img src="{{ public_path('brand/dynamik-logo-primary.png') }}" alt="{{ __('company.name') }}"></div>
        <p>{{ $date }}</p>
        <h1>{{ $title }}</h1>
        @yield('body')
    </body>
</html>
