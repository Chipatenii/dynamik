@extends('mail.layout')

@section('body')
    @if ($count > 0)
    <p style="margin:0 0 24px;">{{ trans_choice('monitoring.ledger_text', $count, ['count' => $count]) }}</p>
    <p style="margin:0 0 24px;">{{ __('monitoring.ledger_numbers', ['numbers' => $numbers]) }}</p>
    @endif
    @if ($employerNumbers !== '')
    <p style="margin:0 0 24px;">{{ __('monitoring.ledger_employers', ['numbers' => $employerNumbers]) }}</p>
    @endif
    <p style="margin:0 0 24px;">{{ __('monitoring.ledger_next') }}</p>
@endsection
