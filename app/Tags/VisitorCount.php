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
     * peak_day, first_day, middle_day, last_day, today_height, countries
     * (rank, first, code, name, flag, visitors, share, bar = width against
     * the top country), country_count and more_countries. Renders nothing before the first visit or when the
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
            'peak' => number_format($stats['peak']),
            'first_day' => $days[0]['label'] ?? '',
            'middle_day' => $days[intdiv($last, 2)]['label'] ?? '',
            'last_day' => $days[$last]['label'] ?? '',
            'today_height' => $days[$last]['height'] ?? 0,
            'peak_day' => $this->bestDay($days),
            'country_count' => number_format($stats['country_count']),
            'country_count_raw' => $stats['country_count'],
            'countries' => array_map(fn (array $country, int $index): array => [
                ...$country,
                'rank' => str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT),
                'first' => $index === 0,
                'bar' => (int) round($country['visitors'] * 100 / max(1, $stats['countries'][0]['visitors'])),
                'visitors' => number_format($country['visitors']),
            ], $stats['countries'], array_keys($stats['countries'])),
            'live_url' => route('visitors.live'),
        ]);
    }

    /**
     * The date of the busiest of the last 30 days (the latest one on a tie),
     * e.g. "15 Dec"; empty when there were no visits.
     *
     * @param  list<array{label: string, visitors: int, height: int}>  $days
     */
    protected function bestDay(array $days): string
    {
        $best = null;
        foreach ($days as $day) {
            if ($day['visitors'] > 0 && ($best === null || $day['visitors'] >= $best['visitors'])) {
                $best = $day;
            }
        }

        return $best['label'] ?? '';
    }
}
