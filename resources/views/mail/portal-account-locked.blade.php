@extends('mail.layout')

@section('body')
    <p style="margin:0 0 16px;">{{ __($lang.'.mail_greeting', ['name' => $name]) }}</p>
    <p style="margin:0 0 24px;">{{ __($lang.'.mail_locked_text', ['attempts' => $attempts, 'minutes' => $minutes]) }}</p>
@endsection
