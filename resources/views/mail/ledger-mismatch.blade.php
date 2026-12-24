@extends('mail.layout')

@section('body')
    <p style="margin:0 0 24px;">{{ trans_choice('monitoring.ledger_text', $count, ['count' => $count]) }}</p>
    <p style="margin:0 0 24px;">{{ __('monitoring.ledger_numbers', ['numbers' => $numbers]) }}</p>
    <p style="margin:0 0 24px;">{{ __('monitoring.ledger_next') }}</p>
@endsection
