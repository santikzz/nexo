@php
    $money = fn ($value) => $currency . ' ' . number_format((float) $value, 2);
    $statusColors = [
        'pending' => ['#ffffff', '#44546f'],
        'partial' => ['#ffffff', '#0c66e4'],
        'paid' => ['#ffffff', '#1f845a'],
        'cancelled' => ['#44546f', '#e5e7eb'],
    ];
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        * { font-family: 'DejaVu Sans', sans-serif; }
        @page { margin: 36px 40px; }
        body { color: #111827; font-size: 12px; margin: 0; }

        .header { width: 100%; border-bottom: 2px solid #111827; padding-bottom: 16px; margin-bottom: 24px; }
        .header td { vertical-align: top; }
        .brand { font-size: 18px; font-weight: bold; }
        .doc-title { font-size: 22px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; text-align: right; }
        .muted { color: #6b7280; }
        .meta { margin-top: 6px; font-size: 11px; }

        .summary { width: 100%; margin-bottom: 24px; border-collapse: separate; border-spacing: 8px 0; }
        .summary td { width: 33%; border: 1px solid #e5e7eb; border-radius: 6px; padding: 12px 14px; }
        .summary .label { font-size: 10px; text-transform: uppercase; letter-spacing: 0.5px; color: #6b7280; }
        .summary .value { font-size: 16px; font-weight: bold; margin-top: 4px; }

        table.items { width: 100%; border-collapse: collapse; }
        table.items th { text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: 0.5px;
            color: #6b7280; border-bottom: 1px solid #d1d5db; padding: 8px 6px; }
        table.items td { padding: 8px 6px; border-bottom: 1px solid #f1f1f1; font-size: 11px; }
        table.items tr:nth-child(even) td { background: #fafafa; }
        .num { text-align: right; white-space: nowrap; }
        .ref { color: #6b7280; }

        .badge { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 9px; font-weight: bold;
            text-transform: uppercase; letter-spacing: 0.3px; }

        tfoot td { border-top: 2px solid #111827; padding: 10px 6px; font-weight: bold; font-size: 12px; }

        .empty { text-align: center; color: #6b7280; padding: 40px 0; }
        .footer { margin-top: 28px; font-size: 10px; color: #9ca3af; text-align: center; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td>
                <div class="brand">{{ $appName }}</div>
                <div class="meta">{{ $project }}</div>
            </td>
            <td>
                <div class="doc-title">{{ $title }}</div>
                <div class="meta muted" style="text-align: right;">
                    {{ $generatedAt }}
                    @if ($range)
                        <br>{{ $range }}
                    @endif
                </div>
            </td>
        </tr>
    </table>

    @if ($summary)
        <table class="summary">
            <tr>
                <td>
                    <div class="label">{{ $labels['billed'] }}</div>
                    <div class="value">{{ $money($summary['billed']) }}</div>
                </td>
                <td>
                    <div class="label">{{ $labels['paid'] }}</div>
                    <div class="value">{{ $money($summary['paid']) }}</div>
                </td>
                <td>
                    <div class="label">{{ $labels['pending'] }}</div>
                    <div class="value">{{ $money($summary['pending']) }}</div>
                </td>
            </tr>
        </table>
    @endif

    @if (count($invoices) === 0)
        <p class="empty">{{ $labels['empty'] }}</p>
    @else
        <table class="items">
            <thead>
                <tr>
                    <th>{{ $labels['ref'] }}</th>
                    <th>{{ $labels['date'] }}</th>
                    <th>{{ $labels['title'] }}</th>
                    <th class="num">{{ $labels['amount'] }}</th>
                    <th class="num">{{ $labels['paid'] }}</th>
                    <th class="num">{{ $labels['pending'] }}</th>
                    <th>{{ $labels['status'] }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($invoices as $invoice)
                    @php [$fg, $bg] = $statusColors[$invoice['status']] ?? ['#44546f', '#e5e7eb']; @endphp
                    <tr>
                        <td class="ref">#{{ $invoice['ref'] }}</td>
                        <td class="muted">{{ $invoice['issued_at'] }}</td>
                        <td>{{ $invoice['title'] }}</td>
                        <td class="num">{{ $money($invoice['amount']) }}</td>
                        <td class="num">{{ $money($invoice['paid_amount']) }}</td>
                        <td class="num">{{ $money($invoice['pending']) }}</td>
                        <td><span class="badge" style="color: {{ $fg }}; background: {{ $bg }};">{{ $invoice['status_label'] }}</span></td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3">{{ $labels['total'] }}</td>
                    <td class="num">{{ $money($totals['amount']) }}</td>
                    <td class="num">{{ $money($totals['paid']) }}</td>
                    <td class="num">{{ $money($totals['pending']) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    @endif

    <div class="footer">{{ $appName }} &middot; {{ $generatedAt }}</div>
</body>
</html>
