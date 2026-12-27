@extends('pdf.layout')

{{-- Room for more rows on each page: a footer of one line and less space around each row. --}}
@section('styles')
            @page { margin: 40px 40px 72px; }
            footer { bottom: -56px; height: 24px; }
            .logo { margin-bottom: 16px; }
            th, td { padding-top: 5px; padding-bottom: 5px; padding-right: 12px; }
            .number { padding-left: 0; padding-right: 12px; }
            th.number { white-space: normal; }
            th:last-child, td:last-child { padding-right: 0; }
@endsection

@section('contacts')
@endsection

@section('body')
    @include('pdf.facts')
    <table>
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th scope="col" @class(['number' => in_array($column['format'], ['number', 'money'], true)])>{{ $column['heading'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    @foreach ($columns as $column)
                        <td @class(['number' => in_array($column['format'], ['number', 'money'], true), 'date' => $column['format'] === 'date'])>{{ $row[$column['key']] }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection
