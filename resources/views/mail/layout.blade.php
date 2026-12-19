{{-- BRAND_UI.md section 7: ink text on white, an emerald button and the company footer from CONTENT.md section 10. The logo joins once the trimmed lockup master arrives. Email clients need inline styles. --}}
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $subject ?? config('app.name') }}</title>
    </head>
    <body style="margin:0;padding:0;background:#FFFFFF;color:#10271F;font-family:'Open Sans',Arial,sans-serif;font-size:16px;line-height:1.5;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#FFFFFF;">
            <tr>
                <td style="padding:24px 16px;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;">
                        <tr>
                            <td style="font-size:18px;font-weight:700;color:#00885A;padding-bottom:24px;">{{ __('company.name') }}</td>
                        </tr>
                        <tr>
                            <td>@yield('body')</td>
                        </tr>
                        <tr>
                            <td style="border-top:1px solid #D5DEDA;padding-top:16px;margin-top:32px;font-size:14px;color:#4A5F57;">
                                {{ __('company.legal_name') }}<br>
                                {{ __('company.description') }}<br>
                                {{ __('company.address') }}<br>
                                {{ __('company.phones') }}<br>
                                {{ __('company.email') }}
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </body>
</html>
