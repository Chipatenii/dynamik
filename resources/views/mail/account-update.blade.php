@extends('mail.layout')

@section('body')
    <p style="margin:0 0 24px;">{{ $text }}</p>
    <p style="margin:0 0 24px;">
        <a href="{{ $link }}" style="display:inline-block;background:#00885A;color:#FFFFFF;font-weight:600;text-decoration:none;padding:12px 24px;border-radius:10px;">{{ $button }}</a>
    </p>
@endsection
