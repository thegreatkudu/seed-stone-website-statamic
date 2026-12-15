<?php

use App\Models\SiteVisit;
use App\Support\VisitorCounter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Statamic\Facades\GlobalSet;

uses(RefreshDatabase::class);

const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/130.0 Safari/537.36';

function visitAs(string $uri, string $userAgent = BROWSER, string $ip = '196.249.97.10'): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])->withHeader('User-Agent', $userAgent)->get($uri);
}

/**
 * Turn the footer counter on or off for one test, then put the file back.
 */
function withFooterCounter(?bool $show, Closure $callback, ?string $label = null): void
{
    $path = base_path('content/globals/default/site_footer.yaml');
    $original = file_get_contents($path);

    try {
        GlobalSet::findByHandle('site_footer')->inDefaultSite()
            ->set('show_visitor_count', $show)
            ->set('visitor_count_label', $label)
            ->save();

        $callback();
    } finally {
        file_put_contents($path, $original);
    }
}

test('a visitor counts once a day however many pages they open', function () {
    visitAs('/');
    visitAs('/features');
    visitAs('/contact');

    expect(SiteVisit::count())->toBe(1)
        ->and(SiteVisit::first()->page_views)->toBe(3)
        ->and(SiteVisit::first()->visited_on->isToday())->toBeTrue();
});

test('different people count separately', function () {
    visitAs('/', BROWSER, '196.249.97.10');
    visitAs('/', BROWSER, '41.59.12.4');
    visitAs('/', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Safari/604.1', '196.249.97.10');

    expect(SiteVisit::count())->toBe(3);
});

test('no IP address or browser string is stored', function () {
    visitAs('/', BROWSER, '196.249.97.10');

    $row = json_encode(SiteVisit::first()->getAttributes());

    expect($row)->not->toContain('196.249')
        ->not->toContain('Chrome')
        ->and(SiteVisit::first()->visitor_hash)->toHaveLength(64);
});

test('robots, missing pages, the control panel and form posts are not counted', function () {
    visitAs('/', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)');
    visitAs('/', 'facebookexternalhit/1.1');
    visitAs('/', '');
    visitAs('/this-page-does-not-exist');
    visitAs('/cp');
    visitAs('/cp/auth/login');
    test()->withHeader('User-Agent', BROWSER)->withHeader('Sec-Purpose', 'prefetch')->get('/');
    test()->withHeader('User-Agent', BROWSER)->post('/!/forms/newsletter', ['email' => 'someone@example.test']);

    expect(SiteVisit::count())->toBe(0);
});

test('the footer shows the count only when switched on in the control panel', function () {
    SiteVisit::factory()->count(1234)->create();

    withFooterCounter(true, function () {
        visitAs('/')->assertSee('<span class="footer_visitors"> · 1,234 visitors</span>', false);
    });

    withFooterCounter(false, function () {
        visitAs('/')->assertDontSee('footer_visitors', false);
    });
});

test('the counter label can be changed in the control panel', function () {
    SiteVisit::factory()->count(3)->create();

    withFooterCounter(true, function () {
        visitAs('/')->assertSee('· 3 wageni', false);
    }, 'wageni');
});

test('the dashboard summary covers today, the week, the month and all time', function () {
    SiteVisit::factory()->daysAgo(0)->count(2)->create(['page_views' => 3]);
    SiteVisit::factory()->daysAgo(5)->count(3)->create(['page_views' => 1]);
    SiteVisit::factory()->daysAgo(20)->count(4)->create(['page_views' => 1]);
    SiteVisit::factory()->daysAgo(90)->count(5)->create(['page_views' => 1]);

    $summary = app(VisitorCounter::class)->summary();

    expect($summary['today'])->toBe(2)
        ->and($summary['week'])->toBe(5)
        ->and($summary['month'])->toBe(9)
        ->and($summary['total'])->toBe(14)
        ->and($summary['views_month'])->toBe(13)
        ->and($summary['days'])->toHaveCount(14)
        ->and($summary['days'][0]['visitors'])->toBe(2)
        ->and($summary['days'][5]['visitors'])->toBe(3);
});

test('pages still load when the visits table is missing', function () {
    Schema::drop('site_visits');

    withFooterCounter(true, function () {
        visitAs('/')->assertSuccessful()->assertDontSee('footer_visitors', false);
    });
});
