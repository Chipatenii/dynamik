<table class="facts">
    @foreach ($facts as $label => $value)
        <tr><th scope="row">{{ $label }}</th><td>{{ $value }}</td></tr>
    @endforeach
</table>
