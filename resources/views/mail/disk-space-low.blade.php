@extends('mail.layout')

@section('body')
    <p style="margin:0 0 24px;">{{ __('monitoring.disk_text', ['percent' => $percentUsed]) }}</p>
@endsection
