@extends('mail.layout')

@section('body')
    <p style="margin:0 0 24px;">{{ $failure }}</p>
    <p style="margin:0 0 24px;">{{ $lastDate === null ? __('monitoring.backup_none') : __('monitoring.backup_last', ['date' => $lastDate]) }}</p>
    <p style="margin:0 0 24px;">{{ __('monitoring.backup_next') }}</p>
@endsection
