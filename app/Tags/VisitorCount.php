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
     * public visitors panel. Inside it: online, today, month, total (all
     * formatted, e.g. "12,480"), since, countries (code, name, flag,
     * visitors), country_count and more_countries. Renders nothing when
     * there are no visits yet or the figures are unavailable.
     */
    public function stats(): string
    {
        $requested = (int) $this->params->get('countries');
        $limit = $requested > 0 ? min(30, $requested) : 8;
        $stats = app(VisitorCounter::class)->publicStats($limit);

        if ($stats === null || $stats['total'] === 0) {
            return '';
        }

        return $this->parse([
            ...$stats,
            'online' => number_format($stats['online']),
            'today' => number_format($stats['today']),
            'month' => number_format($stats['month']),
            'total' => number_format($stats['total']),
            'countries' => array_map(fn (array $country): array => [...$country, 'visitors' => number_format($country['visitors'])], $stats['countries']),
        ]);
    }
}
