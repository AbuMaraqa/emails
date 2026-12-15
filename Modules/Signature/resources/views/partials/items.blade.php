{{-- One contact line: its items with a separator between them. &#32; is a space where the line may
     break (a plain one would go with the line breaks of this file). A number never breaks; an
     address breaks only where it would not fit at all, on a phone. --}}
@foreach ($items as $item)
@if (! $loop->first)
&nbsp;&nbsp;{!! $separator !!}&nbsp;&#32;@endif
@if ($item['label'] !== null)
<span style="color:#5F5E5A;">{{ $item['label'] }}</span>{!! preg_match('/[a-z]/i', $item['text']) ? '&#32;' : '&nbsp;' !!}@endif
@if ($item['href'] !== null)
<a href="{{ $item['href'] }}" @if ($item['ltr']) dir="ltr" @endif style="color:{{ $settings->primaryColor }};text-decoration:none;@if ($item['ltr']) unicode-bidi:embed;{{ preg_match('/[a-z]/i', $item['text']) ? 'word-break:break-word' : 'white-space:nowrap' }}; @endif">{{ $item['text'] }}</a>
@else
<span @if ($item['ltr']) dir="ltr" style="unicode-bidi:embed;{{ preg_match('/[a-z]/i', $item['text']) ? 'word-break:break-word' : 'white-space:nowrap' }};" @endif>{{ $item['text'] }}</span>
@endif
@endforeach
