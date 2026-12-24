@extends('mail.layout')

@section('body')
    <p style="margin:0 0 24px;">{{ $step->alert() }}</p>
    <p style="margin:0 0 24px;">{{ $reason->alert() }}</p>
    <p style="margin:0 0 24px;">{{ __('monitoring.backup_detail', ['detail' => $detail]) }}</p>
    <p style="margin:0 0 24px;">{{ $lastBackup }} {{ __('monitoring.backup_next') }}</p>
@endsection
