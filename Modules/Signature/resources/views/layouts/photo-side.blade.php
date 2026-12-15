{{-- The photo beside the details; the logo and the slogan under a thin line. --}}
@php($columns = $photo === null ? 1 : 2)
<table role="presentation" dir="{{ $dir }}" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;max-width:600px;direction:{{ $dir }};text-align:{{ $start }};{!! $font !!}">
    <tr>
        @if ($photo !== null)
            <td valign="middle" style="padding-{{ $end }}:16px;vertical-align:middle;"><img src="{{ $photo['url'] }}" width="{{ $photo['size'] }}" height="{{ $photo['size'] }}" alt="{{ $photo['alt'] }}" style="display:block;width:{{ $photo['size'] }}px;height:{{ $photo['size'] }}px;border:0;"></td>
        @endif
        <td valign="middle" style="@if ($photo !== null) border-{{ $start }}:2px solid {{ $settings->secondaryColor }};padding-{{ $start }}:16px; @endif vertical-align:middle;">@include('signature::partials.details')</td>
    </tr>
    @if ($logo !== null || $slogan !== null)
        <tr><td colspan="{{ $columns }}" style="padding:12px 0 0;">
            <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse:collapse;border-top:1px solid #E2DFD7;">
                <tr>
                    @if ($logo !== null)
                        <td width="{{ $logo['width'] }}" valign="middle" style="padding:10px 0 0;width:{{ $logo['width'] }}px;vertical-align:middle;"><img src="{{ $logo['url'] }}" width="{{ $logo['width'] }}" height="{{ $logo['height'] }}" alt="{{ $logo['alt'] }}" style="display:block;width:{{ $logo['width'] }}px;height:{{ $logo['height'] }}px;border:0;"></td>
                    @endif
                    @if ($slogan !== null)
                        <td valign="middle" style="padding:10px 0 0;@if ($logo !== null) padding-{{ $start }}:14px; @endif vertical-align:middle;{!! $font !!}font-size:12px;line-height:18px;color:{{ $settings->secondaryColor }};">{{ $slogan }}</td>
                    @endif
                </tr>
            </table>
        </td></tr>
    @endif
    @include('signature::partials.disclaimer')
</table>
