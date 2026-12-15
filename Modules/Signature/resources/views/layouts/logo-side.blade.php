{{-- The owner's Mazaya design: the logo at the side, the slogan and the company's other name below. --}}
@php($columns = $logo === null ? 1 : 2)
<table role="presentation" dir="{{ $dir }}" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;max-width:600px;direction:{{ $dir }};text-align:{{ $start }};{!! $font !!}">
    <tr>
        @if ($logo !== null)
            <td valign="middle" style="padding-{{ $end }}:16px;vertical-align:middle;"><img src="{{ $logo['url'] }}" width="{{ $logo['width'] }}" height="{{ $logo['height'] }}" alt="{{ $logo['alt'] }}" style="display:block;width:{{ $logo['width'] }}px;height:{{ $logo['height'] }}px;border:0;"></td>
        @endif
        <td valign="middle" style="@if ($logo !== null) border-{{ $start }}:2px solid {{ $settings->secondaryColor }};padding-{{ $start }}:16px; @endif vertical-align:middle;">@include('signature::partials.details')</td>
    </tr>
    @if ($slogan !== null || $secondaryCompany !== null)
        <tr><td colspan="{{ $columns }}" style="padding:12px 0 0;">
            <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse:collapse;border-top:1px solid #E2DFD7;">
                <tr><td style="padding:8px 0 0;{!! $font !!}font-size:12px;line-height:18px;color:{{ $settings->secondaryColor }};">
                    {{ $slogan }}
                    @if ($slogan !== null && $secondaryCompany !== null)
                        &nbsp;&nbsp;{!! $separator !!}&nbsp;&#32;&nbsp;
                    @endif
                    @if ($secondaryCompany !== null)
                        <span dir="{{ $otherDir }}" style="color:#5F5E5A;direction:{{ $otherDir }};unicode-bidi:embed;">{{ $secondaryCompany }}</span>
                    @endif
                </td></tr>
            </table>
        </td></tr>
    @endif
    @include('signature::partials.disclaimer')
</table>
