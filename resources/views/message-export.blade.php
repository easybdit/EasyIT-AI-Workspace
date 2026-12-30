<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <style>
        body { font-family: 'Noto Sans Bengali', 'Segoe UI', Arial, sans-serif; color: #1f2937; line-height: 1.6; max-width: 760px; margin: 32px auto; padding: 0 20px; font-size: 12pt; }
        header { border-bottom: 2px solid {{ $brand['primary_color'] ?? '#4f46e5' }}; padding-bottom: 10px; margin-bottom: 24px; }
        header .brand { font-weight: 700; color: {{ $brand['primary_color'] ?? '#4f46e5' }}; }
        header .meta { color: #6b7280; font-size: 10pt; }
        h1 { font-size: 18pt; margin: 4px 0; }
        pre { background: #f3f4f6; padding: 10px; border-radius: 6px; white-space: pre-wrap; font-size: 10pt; }
        code { font-family: Consolas, monospace; }
        table { border-collapse: collapse; } th, td { border: 1px solid #d1d5db; padding: 4px 8px; }
        blockquote { border-left: 3px solid #d1d5db; margin-left: 0; padding-left: 12px; color: #4b5563; }
        @media print { body { margin: 0 auto; } .no-print { display: none; } }
        .no-print { margin-bottom: 16px; }
        .no-print button { padding: 8px 14px; border-radius: 8px; border: 0; background: {{ $brand['primary_color'] ?? '#4f46e5' }}; color: #fff; font-size: 11pt; cursor: pointer; }
    </style>
</head>
<body>
    @if ($print)
        <div class="no-print"><button onclick="window.print()">Save as PDF / Print</button></div>
    @endif
    <header>
        <div class="brand">{{ $brand['name'] ?? config('workspace.name') }}</div>
        <h1>{{ $title }}</h1>
        <div class="meta">{{ $date }}</div>
    </header>
    <main>{!! $body !!}</main>
    @if ($print)
        <script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script>
    @endif
</body>
</html>
