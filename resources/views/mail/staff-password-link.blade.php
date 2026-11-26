@extends('mail.layout')

@section('body')
    <p style="margin:0 0 16px;">{{ __('admin.mail_greeting', ['name' => $name]) }}</p>
    <p style="margin:0 0 24px;">{{ __($invitation ? 'admin.mail_invite_text' : 'admin.mail_reset_text', ['minutes' => config('auth.passwords.staff.expire')]) }}</p>
    <p style="margin:0 0 24px;">
        <a href="{{ $url }}" style="display:inline-block;background:#00885A;color:#FFFFFF;font-weight:600;text-decoration:none;padding:12px 24px;border-radius:10px;">{{ __($invitation ? 'admin.mail_invite_button' : 'admin.mail_reset_button') }}</a>
    </p>
    <p style="margin:0 0 24px;color:#4A5F57;font-size:14px;">{{ __('admin.mail_ignore') }}</p>
@endsection
