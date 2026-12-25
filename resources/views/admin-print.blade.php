<!doctype html><html lang="en"><meta charset="utf-8"><title>{{ $title }}</title>
<style>body{font:14px system-ui;color:#122548;margin:28px}table{width:100%;border-collapse:collapse}th,td{text-align:left;border-bottom:1px solid #ccd4df;padding:8px;overflow-wrap:anywhere}th{text-transform:capitalize;background:#edf3fc}tr{break-inside:avoid}@media print{button{display:none}body{margin:0;font-size:10px}}</style>
<button onclick="window.print()">Print report</button>
<h1>{{ auth()->user()->company->name }} / {{ $title }}</h1>
<table><thead><tr>@foreach($columns as $key)<th>{{ str_replace('_',' ',$key) }}</th>@endforeach</tr></thead><tbody>
@forelse($records as $row)<tr>@foreach($columns as $key)<td>{{ $row->getRawOriginal($key) }}</td>@endforeach</tr>@empty<tr><td>No records</td></tr>@endforelse
</tbody></table></html>
