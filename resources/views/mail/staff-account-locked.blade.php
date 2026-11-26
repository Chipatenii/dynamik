@extends('mail.layout')

@section('body')
    <p style="margin:0 0 16px;">{{ __('admin.mail_greeting', ['name' => $name]) }}</p>
    <p style="margin:0 0 24px;">{{ __('admin.mail_locked_text', ['attempts' => $attempts, 'minutes' => $minutes]) }}</p>
@endsection
