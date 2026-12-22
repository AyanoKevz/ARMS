{{--
    One profile cell: the label on top, the value under it.
    Expects $label, $value. Optional: $span (colspan), $rows (rowspan — the
    addresses and TIN / PRC No., two rows tall as on the printed AF-PCN-A1),
    $strong (bold label), $plain (value keeps its case — e-mail addresses).
--}}
<td @if(($span ?? 1) > 1) colspan="{{ $span }}" @endif @if(($rows ?? 1) > 1) rowspan="{{ $rows }}" @endif>
    <span class="af-label {{ ($strong ?? false) ? 'af-label-strong' : '' }}">{{ $label }}</span>
    <span class="af-value af-block {{ ($plain ?? false) ? 'af-value-plain' : '' }}">{{ $value }}</span>
</td>
