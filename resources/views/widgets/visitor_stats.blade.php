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
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:24px;margin-top:12px">
            <div>
                <div class="text-sm" style="font-weight:600;margin-bottom:4px">Top countries <span class="text-xs" style="font-weight:400;opacity:.65">· last 30 days</span></div>
                @forelse ($summary['countries'] as $country)
                    <div style="display:flex;align-items:center;gap:10px;padding:5px 0;font-size:.8125rem;border-top:1px solid rgba(127,127,127,.18)">
                        @if ($country['flag'])
                            <img src="{{ $country['flag'] }}" alt="" width="20" height="15" style="width:20px;height:15px;border-radius:2px;box-shadow:0 0 0 1px rgba(127,127,127,.25);flex:none">
                        @else
                            <span style="width:20px;height:15px;border-radius:2px;background:rgba(127,127,127,.18);flex:none"></span>
                        @endif
                        <span style="flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $country['name'] }}</span>
                        <span style="flex:none;width:64px;height:6px;border-radius:3px;background:rgba(127,127,127,.15);overflow:hidden"><span style="display:block;height:100%;width:{{ $country['share'] }}%;background:#8a2bf2"></span></span>
                        <span style="flex:none;width:44px;text-align:right">{{ number_format($country['visitors']) }}</span>
                        <span style="flex:none;width:36px;text-align:right;opacity:.65">{{ $country['share'] }}%</span>
                    </div>
                @empty
                    <p class="text-xs" style="opacity:.65;padding:5px 0">No visitors in the last 30 days yet.</p>
                @endforelse
                <p class="text-xs" style="opacity:.55;margin-top:6px">Countries from the visitor's network address. <a href="https://db-ip.com" target="_blank" rel="noopener" style="text-decoration:underline">IP data by DB-IP</a>.</p>
            </div>
            <div>
            <div class="text-sm" style="font-weight:600;margin-bottom:4px">Last 14 days</div>
            <table style="width:100%;font-size:.8125rem;border-collapse:collapse">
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
            </div>
            </div>
        @endif
    </div>
</ui-widget>
