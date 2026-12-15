<?php

use App\Models\SiteVisit;
use App\Support\CountryLookup;
use App\Support\VisitorCounter;
use App\Widgets\VisitorStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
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

/**
 * Set Site Footer values for one test, then put the file back.
 *
 * @param  array<string, mixed>  $values
 */
function withFooter(array $values, Closure $callback): void
{
    $path = base_path('content/globals/default/site_footer.yaml');
    $original = file_get_contents($path);

    try {
        $footer = GlobalSet::findByHandle('site_footer')->inDefaultSite();
        foreach ($values as $key => $value) {
            $footer->set($key, $value);
        }
        $footer->save();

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

test('a visit records the visitor country, not the address', function () {
    visitAs('/', BROWSER, '196.249.97.10');
    visitAs('/', BROWSER, '105.163.0.1');
    visitAs('/', BROWSER, '192.168.1.20');

    expect(SiteVisit::orderBy('id')->pluck('country')->all())->toBe(['TZ', 'KE', null]);
});

test('the country database finds IPv4, IPv6 and mapped addresses', function (string $ip, ?string $country) {
    expect(app(CountryLookup::class)->country($ip))->toBe($country);
})->with([
    ['196.249.97.10', 'TZ'],
    ['105.163.0.1', 'KE'],
    ['81.2.69.142', 'GB'],
    ['8.8.8.8', 'US'],
    ['::ffff:8.8.8.8', 'US'],
    ['2c0f:fe38::1', 'KE'],
    ['127.0.0.1', null],
    ['10.0.0.1', null],
    ['::1', null],
    ['not an address', null],
]);

test('country names come from the bundled list and every listed country has a flag', function () {
    $lookup = app(CountryLookup::class);
    $names = json_decode(file_get_contents(resource_path('geoip/country-names.json')), true);

    expect($lookup->name('TZ'))->toBe('Tanzania')
        ->and($lookup->name('ke'))->toBe('Kenya')
        ->and(count($names))->toBeGreaterThan(240);

    foreach (array_keys($names) as $code) {
        expect(public_path('hmxtech/flags/'.strtolower($code).'.svg'))->toBeFile();
    }
});

test('the dashboard lists the top countries with flags, then other and unknown', function () {
    SiteVisit::factory()->daysAgo(1)->from('TZ')->count(6)->create();
    SiteVisit::factory()->daysAgo(2)->from('KE')->count(2)->create();
    SiteVisit::factory()->daysAgo(2)->from('UG')->count(1)->create();
    SiteVisit::factory()->daysAgo(3)->from(null)->count(1)->create();
    SiteVisit::factory()->daysAgo(60)->from('US')->count(9)->create();

    $countries = app(VisitorCounter::class)->topCountries(now()->subDays(29)->startOfDay(), 2);

    expect($countries)->toBe([
        ['code' => 'TZ', 'name' => 'Tanzania', 'flag' => '/hmxtech/flags/tz.svg', 'visitors' => 6, 'share' => 60],
        ['code' => 'KE', 'name' => 'Kenya', 'flag' => '/hmxtech/flags/ke.svg', 'visitors' => 2, 'share' => 20],
        ['code' => null, 'name' => 'Other countries', 'flag' => null, 'visitors' => 1, 'share' => 10],
        ['code' => null, 'name' => 'Unknown', 'flag' => null, 'visitors' => 1, 'share' => 10],
    ]);

    $html = (new VisitorStats)->html()->render();

    expect($html)->toContain('Top countries')
        ->toContain('src="/hmxtech/flags/tz.svg"')
        ->toContain('Tanzania')
        ->toContain('IP data by DB-IP');
});

test('the update command rebuilds the country files from a DB-IP file', function () {
    $directory = storage_path('framework/testing/geoip-'.uniqid());
    mkdir($directory, 0777, true);
    copy(resource_path('geoip/country-names.json'), $directory.'/country-names.json');

    $rows = [];
    for ($i = 0; $i < 1500; $i++) {
        $rows[] = long2ip($i * 65536).','.long2ip($i * 65536 + 65535).','.($i % 2 ? 'TZ' : 'KE');
        $rows[] = sprintf('2c0f:%x::,2c0f:%x:ffff:ffff:ffff:ffff:ffff:ffff,%s', $i, $i, $i % 2 ? 'TZ' : 'KE');
    }
    file_put_contents($directory.'/sample.csv', implode("\n", $rows)."\n");

    app()->instance(CountryLookup::class, new CountryLookup($directory));

    try {
        $this->artisan('visitors:update-countries', ['--file' => $directory.'/sample.csv'])
            ->expectsOutputToContain('Countries updated')
            ->assertSuccessful();

        $lookup = new CountryLookup($directory);

        expect($lookup->country('0.1.0.5'))->toBe('TZ')
            ->and($lookup->country('0.2.0.5'))->toBe('KE')
            ->and($lookup->country('2c0f:3::1'))->toBe('TZ');

        file_put_contents($directory.'/broken.csv', "not,a,database\n");
        $this->artisan('visitors:update-countries', ['--file' => $directory.'/broken.csv'])->assertFailed();

        expect((new CountryLookup($directory))->country('0.1.0.5'))->toBe('TZ');
    } finally {
        File::deleteDirectory($directory);
    }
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

test('the switch and label have their own Visitor Counter tab in Site Footer', function () {
    $blueprint = GlobalSet::findByHandle('site_footer')->blueprint();
    $tab = $blueprint->tabs()->first(fn ($tab) => $tab->handle() === 'visitor_counter');

    expect($tab)->not->toBeNull()
        ->and($tab->display())->toBe('Visitor Counter')
        ->and($tab->fields()->all()->keys()->all())->toBe(['show_visitor_count', 'visitor_count_label', 'show_visitor_panel', 'visitor_panel_countries', 'visitor_panel_heading', 'visitor_panel_text', 'visitor_panel_labels'])
        ->and($blueprint->field('show_visitor_count')->type())->toBe('toggle');

    $bottomBar = $blueprint->tabs()->first(fn ($tab) => $tab->handle() === 'bottom');

    expect($bottomBar->fields()->all()->keys()->all())->not->toContain('show_visitor_count');
});

test('the public figures cover online now, today, this month and all time', function () {
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(12, 0));

    SiteVisit::factory()->count(2)->create(['visited_on' => now()->toDateString(), 'updated_at' => now()->subMinutes(2)]);
    SiteVisit::factory()->create(['visited_on' => now()->toDateString(), 'updated_at' => now()->subHour()]);
    SiteVisit::factory()->count(4)->create(['visited_on' => '2026-12-03', 'updated_at' => '2026-12-03 10:00:00']);
    SiteVisit::factory()->count(5)->create(['visited_on' => '2026-11-20', 'updated_at' => '2026-11-20 10:00:00']);

    $stats = app(VisitorCounter::class)->publicStats();

    expect($stats['online'])->toBe(2)
        ->and($stats['today'])->toBe(3)
        ->and($stats['week'])->toBe(3)
        ->and($stats['month'])->toBe(7)
        ->and($stats['views_month'])->toBe((int) SiteVisit::where('visited_on', '>=', '2026-12-01')->sum('page_views'))
        ->and($stats['total'])->toBe(12)
        ->and($stats['since'])->toBe('20 November 2026');
});

test('online now is never below one, because someone is reading the page', function () {
    SiteVisit::factory()->daysAgo(3)->create(['updated_at' => now()->subDays(3)]);

    expect(app(VisitorCounter::class)->publicStats()['online'])->toBe(1);
});

test('the public countries are all time, most first, with the rest counted', function () {
    SiteVisit::factory()->from('TZ')->count(5)->create();
    SiteVisit::factory()->from('KE')->count(3)->create();
    SiteVisit::factory()->from('US')->count(2)->create();
    SiteVisit::factory()->from('UG')->create();
    SiteVisit::factory()->count(4)->create(['country' => null]);

    $stats = app(VisitorCounter::class)->publicStats(2);

    expect($stats['countries'])->toBe([
        ['code' => 'TZ', 'name' => 'Tanzania', 'flag' => '/hmxtech/flags/tz.svg', 'visitors' => 5, 'share' => 45],
        ['code' => 'KE', 'name' => 'Kenya', 'flag' => '/hmxtech/flags/ke.svg', 'visitors' => 3, 'share' => 27],
    ])
        ->and($stats['country_count'])->toBe(4)
        ->and($stats['more_countries'])->toBe(2);
});

test('the website traffic section shows figures, flags and country names below the footer', function () {
    SiteVisit::factory()->from('TZ')->count(1200)->create();
    SiteVisit::factory()->from('KE')->count(3)->create();

    withFooter(['show_visitor_panel' => true], function () {
        visitAs('/')
            ->assertSuccessful()
            ->assertSee('Visitors from around the world')
            ->assertSeeInOrder(['class="footer"', 'class="section visits"', 'reading the site right now', 'Today', 'This week', 'This month', 'All time', '1,203', 'Page views this month', 'Visitors, last 30 days'], false)
            ->assertSee('<img src="/hmxtech/flags/tz.svg" alt="" width="21" height="15" loading="lazy" class="visits_flag">', false)
            ->assertSeeInOrder(['<span class="visits_rank mono-label">01</span>', '<span class="visits_name">Tanzania</span>', '<span class="visits_share mono-label">100%</span>', '<span class="visits_count">1,200</span>'], false)
            ->assertSeeInOrder(['<span class="visits_rank mono-label">02</span>', '<span class="visits_name">Kenya</span>'], false)
            ->assertSee('<polyline class="visits_line" points="0,', false)
            ->assertSee(' 290,', false)
            ->assertSee('data-live-url="'.route('visitors.live').'"', false)
            ->assertSee('/hmxtech/js/hmxtech-visitors.js', false)
            ->assertSee('Counting since')
            ->assertDontSee('196.249.97.10');
    });
});

test('the website traffic section is hidden when switched off', function () {
    SiteVisit::factory()->from('TZ')->count(5)->create();

    withFooter(['show_visitor_panel' => false], function () {
        visitAs('/')->assertSuccessful()->assertDontSee('class="section visits"', false);
    });
});

test('the website traffic section is hidden until there is a first visit', function () {
    withFooter(['show_visitor_panel' => true], function () {
        visitAs('/')->assertSuccessful()->assertDontSee('class="section visits"', false);
    });
});

test('the heading, labels and number of flags come from the control panel', function () {
    SiteVisit::factory()->from('TZ')->count(3)->create();
    SiteVisit::factory()->from('KE')->count(2)->create();
    SiteVisit::factory()->from('UG')->create();

    withFooter([
        'show_visitor_panel' => true,
        'visitor_panel_countries' => 1,
        'visitor_panel_heading' => 'Wageni kutoka duniani kote',
        'visitor_panel_text' => 'Wahandisi na wateja waliotembelea tovuti hii.',
        'visitor_panel_labels' => ['online' => 'Wako mtandaoni', 'today' => 'Leo', 'week' => 'Wiki hii', 'month' => 'Mwezi huu', 'total' => 'Jumla', 'since' => 'Tangu', 'more' => 'nchi nyingine', 'chart' => 'Wageni, siku 30 zilizopita', 'countries' => 'Wanatoka wapi'],
    ], function () {
        visitAs('/')
            ->assertSee('Wageni kutoka duniani kote')
            ->assertSee('Wahandisi na wateja waliotembelea tovuti hii.')
            ->assertSeeInOrder(['Wako mtandaoni', 'Leo', 'Wiki hii', 'Mwezi huu', 'Jumla', 'Wageni, siku 30 zilizopita', 'Wanatoka wapi'])
            ->assertSee('<span class="visits_name">Tanzania</span>', false)
            ->assertDontSee('<span class="visits_name">Kenya</span>', false)
            ->assertSee('+ 2 nchi nyingine')
            ->assertSee('Tangu');
    });
});

test('the website traffic section leaves pages working when the visits table is missing', function () {
    Schema::drop('site_visits');

    withFooter(['show_visitor_panel' => true], function () {
        visitAs('/')->assertSuccessful()->assertDontSee('class="section visits"', false);
    });
});

test('the chart covers the last 30 days, today last, scaled to the best day', function () {
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(12, 0));

    SiteVisit::factory()->count(4)->create(['visited_on' => '2026-12-15']);
    SiteVisit::factory()->count(2)->create(['visited_on' => '2026-12-10']);
    SiteVisit::factory()->count(9)->create(['visited_on' => '2026-11-01']);

    $stats = app(VisitorCounter::class)->publicStats();

    expect($stats['days'])->toHaveCount(30)
        ->and($stats['days'][0])->toBe(['label' => '16 Nov', 'visitors' => 0, 'height' => 0])
        ->and($stats['days'][24])->toBe(['label' => '10 Dec', 'visitors' => 2, 'height' => 50])
        ->and($stats['days'][29])->toBe(['label' => '15 Dec', 'visitors' => 4, 'height' => 100])
        ->and($stats['peak'])->toBe(4)
        ->and($stats['week'])->toBe(6);
});

test('the live figures are served while the section is switched on', function () {
    SiteVisit::factory()->from('TZ')->count(3)->create();

    withFooter(['show_visitor_panel' => true], function () {
        $this->getJson(route('visitors.live'))
            ->assertSuccessful()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonStructure(['online', 'today', 'week', 'month', 'total', 'views_month', 'updated_at'])
            ->assertJsonPath('total', 3)
            ->assertJsonMissingPath('countries');
    });
});

test('the live figures are not found while the section is switched off', function () {
    withFooter(['show_visitor_panel' => false], function () {
        $this->getJson(route('visitors.live'))->assertNotFound();
    });
});

test('polling the live figures keeps a reader online without counting a new visit', function () {
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(12, 0));

    withFooter(['show_visitor_panel' => true], function () {
        visitAs('/')->assertSuccessful();
        expect(SiteVisit::count())->toBe(1);

        $this->travel(10)->minutes();
        expect(app(VisitorCounter::class)->liveFigures()['online'])->toBe(1);

        test()->withServerVariables(['REMOTE_ADDR' => '196.249.97.10'])->withHeader('User-Agent', BROWSER)
            ->getJson(route('visitors.live'))->assertSuccessful();

        expect(SiteVisit::count())->toBe(1)
            ->and(SiteVisit::first()->updated_at->toDateTimeString())->toBe('2026-12-15 12:10:00');

        test()->withServerVariables(['REMOTE_ADDR' => '41.59.1.1'])->withHeader('User-Agent', BROWSER)
            ->getJson(route('visitors.live'))->assertSuccessful();

        expect(SiteVisit::count())->toBe(1);
    });
});

test('the chart line runs from the first day on the left to today on the right', function () {
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(12, 0));
    SiteVisit::factory()->count(4)->create(['visited_on' => '2026-12-15']);
    SiteVisit::factory()->count(2)->create(['visited_on' => '2026-11-16']);

    withFooter(['show_visitor_panel' => true], function () {
        $html = visitAs('/')->assertSuccessful()->getContent();

        preg_match('/<polyline class="visits_line" points="([^"]+)"/', $html, $match);
        $points = explode(' ', $match[1]);

        expect($points)->toHaveCount(30)
            ->and($points[0])->toBe('0,50')
            ->and($points[29])->toBe('290,0')
            ->and($html)->toContain('<polygon class="visits_area" points="0,100 0,50 ')
            ->and($html)->toContain('<span>16 Nov</span><span>30 Nov</span><span>15 Dec</span>');
    });
});
