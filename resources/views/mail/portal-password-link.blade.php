@extends('mail.layout')

@section('body')
    <p style="margin:0 0 16px;">{{ __($lang.'.mail_greeting', ['name' => $name]) }}</p>
    <p style="margin:0 0 24px;">{{ __($lang.($invitation ? '.mail_invite_text' : '.mail_reset_text'), ['minutes' => config('auth.passwords.staff.expire')]) }}</p>
    <p style="margin:0 0 24px;">
        <a href="{{ $url }}" style="display:inline-block;background:#00885A;color:#FFFFFF;font-weight:600;text-decoration:none;padding:12px 24px;border-radius:10px;">{{ __($lang.($invitation ? '.mail_invite_button' : '.mail_reset_button')) }}</a>
    </p>
    <p style="margin:0 0 24px;color:#4A5F57;font-size:14px;">{{ __($lang.'.mail_ignore') }}</p>
@endsection
