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
     * countries (code, name, flag, visitors, share), country_count and
     * more_countries. Renders nothing before the first visit or when the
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

        return $this->parse([
            ...$stats,
            ...$figures,
            'peak' => number_format($stats['peak']),
            'countries' => array_map(fn (array $country): array => [...$country, 'visitors' => number_format($country['visitors'])], $stats['countries']),
            'live_url' => route('visitors.live'),
        ]);
    }
}
