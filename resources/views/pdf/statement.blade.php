@extends('pdf.layout')

@section('body')
    @include('pdf.facts')
    <table>
        <thead>
            <tr>
                <th scope="col">{{ __('documents.date_column') }}</th>
                <th scope="col">{{ __('documents.details_column') }}</th>
                <th scope="col" class="number">{{ __('documents.added_column') }}</th>
                <th scope="col" class="number">{{ __('documents.taken_column') }}</th>
                <th scope="col" class="number">{{ __('documents.balance_column') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $line)
                <tr>
                    <td style="white-space: nowrap;">{{ $line['date'] }}</td>
                    <td>{{ $line['details'] }}</td>
                    <td class="number">{{ $line['added'] }}</td>
                    <td class="number">{{ $line['taken'] }}</td>
                    <td class="number">{{ $line['balance'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p>{{ __('documents.statement_charges_note') }}</p>
    <p>{{ __('documents.statement_help_note') }}</p>
@endsection
