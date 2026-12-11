<div class="row">
    <div class="col-lg-12 text-center"><h1>{{ $data['title'] }}</h1></div>
    <div class="col-lg-12">
        <table>
            <thead>
                @foreach ($data['info'] ?? [] as $label => $value)
                    <tr>
                        <th>{{ $label }}</th>
                        <th></th>
                        <th>{{ $value }}</th>
                        @for ($column = 3; $column < count($data['data']->first() ?? []); $column++)
                            <th></th>
                        @endfor
                    </tr>
                @endforeach
                <tr>
                    <th>{{ translate('Filter Criteria') }}</th>
                    <th></th>
                    <th>{{ translate('Search Bar Content') }}: {{ $data['search'] ?? translate('N/A') }}</th>
                    @for ($column = 3; $column < count($data['data']->first() ?? []); $column++)
                        <th></th>
                    @endfor
                </tr>
                <tr>
                    @foreach (($data['data']->first() ?? []) as $header => $ignore)
                        <th>{{ $header }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($data['data'] as $row)
                    <tr>
                        @foreach ($row as $header => $value)
                            <td @if (in_array($header, $data['text_columns'] ?? [], true)) data-type="s" @endif>{{ $value }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
