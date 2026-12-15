{{-- The legal note, in the signature's own width. --}}
@if ($disclaimer !== [])
    <tr><td @isset($columns) colspan="{{ $columns }}" @endisset style="padding:10px 0 0;{!! $font !!}font-size:11px;line-height:17px;color:#8A8880;">@foreach ($disclaimer as $line)@if (! $loop->first)<br>@endif{{ $line }}@endforeach</td></tr>
@endif
