<?php

namespace App\Tags;

use App\Support\VisitorCounter;
use Statamic\Tags\Tags;

class VisitorCount extends Tags
{
    /**
     * The {{ visitor_count }} tag: visitors since counting started, for
     * example "12,480", or nothing when the count is unavailable.
     */
    public function index(): string
    {
        $total = app(VisitorCounter::class)->total();

        return $total === null ? '' : number_format($total);
    }

    /**
     * The {{ visitor_count:stats }} ... {{ /visitor_count:stats }} pair: the
     * public Website Traffic section. Inside it: online, today, week, month,
     * total and views_month (formatted, e.g. "12,480", with the plain
     * number in *_raw), since, days (label, visitors, height), peak,
     * chart_line and chart_area (SVG points), first_day, middle_day,
     * last_day, today_height, countries (rank, code, name, flag, visitors,
     * share), country_count and more_countries. Renders nothing before the first visit or when the
     * figures are unavailable.
     */
    public function stats(): string
    {
        $requested = (int) $this->params->get('countries');
        $limit = $requested > 0 ? min(30, $requested) : 8;
        $stats = app(VisitorCounter::class)->publicStats($limit);

        if ($stats === null || $stats['total'] === 0) {
            return '';
        }

        $figures = [];
        foreach (['online', 'today', 'week', 'month', 'total', 'views_month'] as $key) {
            $figures[$key] = number_format($stats[$key]);
            $figures[$key.'_raw'] = $stats[$key];
        }

        $days = $stats['days'];
        $last = count($days) - 1;

        return $this->parse([
            ...$stats,
            ...$figures,
            ...$this->chartPoints($days),
            'peak' => number_format($stats['peak']),
            'first_day' => $days[0]['label'] ?? '',
            'middle_day' => $days[intdiv($last, 2)]['label'] ?? '',
            'last_day' => $days[$last]['label'] ?? '',
            'today_height' => $days[$last]['height'] ?? 0,
            'countries' => array_map(fn (array $country, int $index): array => [
                ...$country,
                'rank' => str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT),
                'visitors' => number_format($country['visitors']),
            ], $stats['countries'], array_keys($stats['countries'])),
            'live_url' => route('visitors.live'),
        ]);
    }

    /**
     * SVG points for the 30-day line chart, in a 290 x 100 view box (ten
     * units per day, 100 = the best day at the top).
     *
     * @param  list<array{label: string, visitors: int, height: int}>  $days
     * @return array{chart_line: string, chart_area: string}
     */
    protected function chartPoints(array $days): array
    {
        $step = count($days) > 1 ? 290 / (count($days) - 1) : 0;
        $points = [];
        foreach ($days as $index => $day) {
            $points[] = round($index * $step, 2).','.(100 - $day['height']);
        }
        $line = implode(' ', $points);

        return [
            'chart_line' => $line,
            'chart_area' => $line === '' ? '' : '0,100 '.$line.' 290,100',
        ];
    }
}
