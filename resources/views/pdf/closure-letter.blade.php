@extends('pdf.layout')

@section('body')
    @if ($draft)
        <p><strong>{{ __('documents.closure_draft_note') }}</strong></p>
    @endif
    <p>{{ __('documents.closure_greeting', ['name' => $name]) }}</p>
    <p>{{ __('documents.closure_text') }}</p>
    @include('pdf.facts')
    <p>{{ __('documents.closure_scope') }}</p>
    <p>{{ __('documents.closure_ending') }}</p>
    @if ($signature !== null)
        <img src="{{ $signature }}" alt="" style="height: 64px;">
    @else
        <div style="height: 64px;"></div>
    @endif
    <p>
        <strong>{{ __('documents.closure_signatory_name') }}</strong><br>
        {{ __('documents.closure_signatory_title') }}<br>
        {{ __('company.legal_name') }}
    </p>
@endsection
