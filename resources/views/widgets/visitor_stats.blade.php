<ui-widget title="Website visitors">
    <div class="px-4 py-3">
        @if ($summary === null)
            <p class="text-sm">The visitor counter is not set up yet. Run <code>php artisan migrate</code> on the server.</p>
        @else
            <div style="display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px">
                @foreach ([['Today', $summary['today']], ['Last 7 days', $summary['week']], ['Last 30 days', $summary['month']], ['All time', $summary['total']]] as [$label, $value])
                    <div>
                        <div class="text-xs" style="opacity:.65">{{ $label }}</div>
                        <div style="font-size:1.5rem;font-weight:600;line-height:1.3">{{ number_format($value) }}</div>
                    </div>
                @endforeach
            </div>
            <p class="text-xs" style="opacity:.65;margin-top:6px">
                {{ number_format($summary['views_month']) }} page views in the last 30 days.
                @if ($summary['since']) Counting since {{ $summary['since'] }}. @endif
                Each person counts once a day; robots and the control panel are left out.
            </p>
            <table style="width:100%;margin-top:12px;font-size:.8125rem;border-collapse:collapse">
                <thead>
                    <tr style="text-align:left;opacity:.65">
                        <th style="padding:4px 0;font-weight:500">Day</th>
                        <th style="padding:4px 0;font-weight:500;text-align:right">Visitors</th>
                        <th style="padding:4px 0;font-weight:500;text-align:right">Page views</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($summary['days'] as $day)
                        <tr style="border-top:1px solid rgba(127,127,127,.18)">
                            <td style="padding:4px 0">{{ $day['date']->isToday() ? 'Today' : $day['date']->format('D j M') }}</td>
                            <td style="padding:4px 0;text-align:right">{{ number_format($day['visitors']) }}</td>
                            <td style="padding:4px 0;text-align:right">{{ number_format($day['views']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</ui-widget>
