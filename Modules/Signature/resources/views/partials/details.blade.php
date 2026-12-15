{{-- The person and how to reach them: a table of its own, one row for each thing there is. --}}
<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;">
    <tr><td style="{!! $font !!}font-size:{{ $nameSize }}px;line-height:{{ $nameSize + 7 }}px;font-weight:bold;color:{{ $settings->primaryColor }};">{{ $name }}</td></tr>
    @if ($secondaryName !== null)
        <tr><td style="{!! $font !!}font-size:13px;line-height:20px;color:{{ $settings->primaryColor }};"><span dir="{{ $otherDir }}" style="direction:{{ $otherDir }};unicode-bidi:embed;">{{ $secondaryName }}</span></td></tr>
    @endif
    @if ($position !== [])
        <tr><td style="{!! $font !!}font-size:13px;line-height:20px;color:#5F5E5A;">{{ implode(' · ', $position) }}</td></tr>
    @endif
    @if ($company !== null)
        <tr><td style="{!! $font !!}font-size:13px;line-height:20px;font-weight:bold;color:{{ $settings->primaryColor }};">{{ $company }}</td></tr>
    @endif
    @foreach ($rows as $items)
        <tr><td style="padding:{{ $loop->first ? '8px 0 2px' : '2px 0' }};{!! $font !!}font-size:13px;line-height:20px;color:{{ $settings->textColor }};"><span style="color:{{ $settings->secondaryColor }};font-size:10px;">&#9670;</span>&nbsp;&nbsp;@include('signature::partials.items')</td></tr>
    @endforeach
</table>
