<?php

namespace App\Support;

use App\Models\SiteVisit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Counts website visitors without cookies and without storing IP addresses.
 *
 * Each person counts once per day. Counting never breaks a page: if the
 * table is missing or the database is down, the visit is skipped.
 */
class VisitorCounter
{
    public function __construct(protected CountryLookup $countries) {}

    /**
     * Browsers that announce themselves as robots, crawlers or link previews.
     */
    protected const BOT_PATTERN = '/bot|crawl|spider|slurp|preview|fetch|monitor|lighthouse|headless|curl|wget|python|java\/|go-http|okhttp|axios|node-fetch|facebookexternalhit|whatsapp|telegram/i';

    /**
     * Record the visit behind a finished page view, if it is one to count.
     */
    public function record(Request $request, Response $response): void
    {
        if (! $this->shouldCount($request, $response)) {
            return;
        }

        try {
            $today = now()->toDateString();
            $hash = $this->visitorHash($request, $today);

            $added = SiteVisit::query()->insertOrIgnore([
                'visited_on' => $today,
                'visitor_hash' => $hash,
                'country' => $this->countries->country($request->ip()),
                'page_views' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($added === 0) {
                SiteVisit::query()
                    ->where('visited_on', $today)
                    ->where('visitor_hash', $hash)
                    ->update(['page_views' => DB::raw('page_views + 1'), 'updated_at' => now()]);
            }
        } catch (Throwable $exception) {
            Log::warning('Visitor not counted: '.$exception->getMessage());
        }
    }

    /**
     * Only successful page loads by people count: no robots, no control
     * panel, no form posts, no prefetches, no files.
     */
    public function shouldCount(Request $request, Response $response): bool
    {
        $userAgent = (string) $request->userAgent();
        $cpRoute = trim((string) config('statamic.cp.route', 'cp'), '/');

        return $request->isMethod('GET')
            && $response->getStatusCode() === 200
            && str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            && $userAgent !== ''
            && preg_match(self::BOT_PATTERN, $userAgent) !== 1
            && ! $request->is($cpRoute, $cpRoute.'/*', '!/*')
            && ! in_array(strtolower((string) ($request->header('Sec-Purpose') ?? $request->header('Purpose'))), ['prefetch', 'prerender'], true)
            && ! $request->ajax();
    }

    /**
     * A keyed hash of the day, IP address and browser. The app key makes it
     * impossible to work back to an IP address; the day makes it change
     * every day.
     */
    public function visitorHash(Request $request, string $day): string
    {
        return hash_hmac('sha256', $day.'|'.$request->ip().'|'.$request->userAgent(), (string) config('app.key'));
    }

    /**
     * Visitors since counting started, or null when the count is unavailable.
     */
    public function total(): ?int
    {
        try {
            return SiteVisit::query()->count();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Minutes since a visitor's last page view during which they count as
     * online now.
     */
    public const ONLINE_MINUTES = 5;

    /**
     * Figures for the public visitors panel, cached for a minute so the
     * footer costs almost nothing. Null when the figures are unavailable.
     *
     * @return array{online: int, today: int, month: int, total: int, since: ?string, countries: list<array{code: string, name: string, flag: ?string, visitors: int}>, country_count: int, more_countries: int}|null
     */
    public function publicStats(int $countryLimit = 8): ?array
    {
        try {
            return Cache::remember('visitors:public:'.$countryLimit, 60, function () use ($countryLimit): array {
                $today = now()->startOfDay();

                $countries = SiteVisit::query()
                    ->whereNotNull('country')
                    ->selectRaw('country, count(*) as visitors')
                    ->groupBy('country')
                    ->orderByDesc('visitors')
                    ->orderBy('country')
                    ->get();

                $first = SiteVisit::query()->min('visited_on');

                return [
                    // Whoever is reading the page is online too, though their
                    // visit is recorded only after the page is sent.
                    'online' => max(1, SiteVisit::query()->where('updated_at', '>=', now()->subMinutes(self::ONLINE_MINUTES))->count()),
                    'today' => SiteVisit::query()->where('visited_on', '>=', $today->toDateString())->count(),
                    'month' => SiteVisit::query()->where('visited_on', '>=', $today->copy()->startOfMonth()->toDateString())->count(),
                    'total' => SiteVisit::query()->count(),
                    'since' => $first ? Carbon::parse($first)->format('j F Y') : null,
                    'countries' => $countries->take($countryLimit)->map(fn (SiteVisit $row): array => [
                        'code' => $row->country,
                        'name' => $this->countries->name($row->country),
                        'flag' => $this->flagUrl($row->country),
                        'visitors' => (int) $row->visitors,
                    ])->values()->all(),
                    'country_count' => $countries->count(),
                    'more_countries' => max(0, $countries->count() - $countryLimit),
                ];
            });
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The flag image of a country, or null when there is none.
     */
    public function flagUrl(string $code): ?string
    {
        $file = 'hmxtech/flags/'.strtolower($code).'.svg';

        return is_file(public_path($file)) ? '/'.$file : null;
    }

    /**
     * Figures for the control panel dashboard.
     *
     * @return array{today: int, week: int, month: int, total: int, views_month: int, since: ?string, days: list<array{date: Carbon, visitors: int, views: int}>, countries: list<array{code: ?string, name: string, flag: ?string, visitors: int, share: int}>}
     */
    public function summary(int $days = 14): array
    {
        $today = now()->startOfDay();
        $since = $today->copy()->subDays($days - 1);

        $daily = SiteVisit::query()
            ->where('visited_on', '>=', $since->toDateString())
            ->selectRaw('visited_on, count(*) as visitors, sum(page_views) as views')
            ->groupBy('visited_on')
            ->get()
            ->keyBy(fn (SiteVisit $row): string => $row->visited_on->toDateString());

        $rows = [];
        for ($date = $today->copy(); $date->gte($since); $date->subDay()) {
            $row = $daily->get($date->toDateString());
            $rows[] = ['date' => $date->copy(), 'visitors' => (int) ($row->visitors ?? 0), 'views' => (int) ($row->views ?? 0)];
        }

        $countFrom = fn (int $daysBack): int => SiteVisit::query()
            ->where('visited_on', '>=', $today->copy()->subDays($daysBack - 1)->toDateString())
            ->count();

        $first = SiteVisit::query()->min('visited_on');

        return [
            'today' => $countFrom(1),
            'week' => $countFrom(7),
            'month' => $countFrom(30),
            'total' => SiteVisit::query()->count(),
            'views_month' => (int) SiteVisit::query()->where('visited_on', '>=', $today->copy()->subDays(29)->toDateString())->sum('page_views'),
            'since' => $first ? Carbon::parse($first)->format('j M Y') : null,
            'days' => $rows,
            'countries' => $this->topCountries($today->copy()->subDays(29)),
        ];
    }

    /**
     * Visitors per country since a day, most first; the rest grouped as
     * "Other countries" and unknown places as "Unknown".
     *
     * @return list<array{code: ?string, name: string, flag: ?string, visitors: int, share: int}>
     */
    public function topCountries(Carbon $since, int $limit = 10): array
    {
        $counts = SiteVisit::query()
            ->where('visited_on', '>=', $since->toDateString())
            ->selectRaw('country, count(*) as visitors')
            ->groupBy('country')
            ->orderByDesc('visitors')
            ->get();

        $total = max(1, (int) $counts->sum('visitors'));
        $known = $counts->whereNotNull('country')->values();
        $unknown = (int) $counts->whereNull('country')->sum('visitors');
        $rest = (int) $known->slice($limit)->sum('visitors');

        $rows = $known->take($limit)->map(fn (SiteVisit $row): array => [
            'code' => $row->country,
            'name' => $this->countries->name($row->country),
            'flag' => $this->flagUrl($row->country),
            'visitors' => (int) $row->visitors,
            'share' => (int) round($row->visitors * 100 / $total),
        ])->all();

        foreach ([['Other countries', $rest], ['Unknown', $unknown]] as [$name, $visitors]) {
            if ($visitors > 0) {
                $rows[] = ['code' => null, 'name' => $name, 'flag' => null, 'visitors' => $visitors, 'share' => (int) round($visitors * 100 / $total)];
            }
        }

        return $rows;
    }
}
