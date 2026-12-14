@extends('mail.layout')

@section('body')
    <p style="margin:0 0 16px;">{{ __('employer.mail_greeting', ['name' => $name]) }}</p>
    <p style="margin:0 0 24px;">{{ __('employer.mail_applicant_text', ['minutes' => config('auth.passwords.employers.expire')]) }}</p>
    <p style="margin:0 0 24px;">
        <a href="{{ $url }}" style="display:inline-block;background:#00885A;color:#FFFFFF;font-weight:600;text-decoration:none;padding:12px 24px;border-radius:10px;">{{ __('employer.mail_applicant_button') }}</a>
    </p>
    <p style="margin:0 0 24px;color:#4A5F57;font-size:14px;">{{ __('employer.mail_ignore') }}</p>
@endsection
