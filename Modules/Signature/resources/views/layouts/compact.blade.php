{{-- Text only: who, then how to reach them. --}}
<table role="presentation" dir="{{ $dir }}" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;max-width:600px;direction:{{ $dir }};text-align:{{ $start }};{!! $font !!}">
    <tr><td style="{!! $font !!}font-size:13px;line-height:22px;color:#5F5E5A;">
        <span style="font-size:{{ $nameSize - 2 }}px;font-weight:bold;color:{{ $settings->primaryColor }};">{{ $name }}</span>
        @if ($secondaryName !== null)
            &nbsp;&#32;<span dir="{{ $otherDir }}" style="color:{{ $settings->primaryColor }};direction:{{ $otherDir }};unicode-bidi:embed;">{{ $secondaryName }}</span>
        @endif
        @foreach (array_filter([implode(' · ', $position), $company]) as $part)
            &nbsp;&nbsp;{!! $separator !!}&nbsp;&#32;{{ $part }}
        @endforeach
    </td></tr>
    @if ($rows !== [])
        <tr><td style="{!! $font !!}font-size:13px;line-height:22px;color:{{ $settings->textColor }};">@include('signature::partials.items', ['items' => array_merge(...$rows)])</td></tr>
    @endif
    @if ($slogan !== null)
        <tr><td style="padding:4px 0 0;{!! $font !!}font-size:12px;line-height:18px;color:{{ $settings->secondaryColor }};">{{ $slogan }}</td></tr>
    @endif
    @include('signature::partials.disclaimer')
</table>
