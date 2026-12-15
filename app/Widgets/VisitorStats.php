<?php

namespace App\Widgets;

use App\Support\VisitorCounter;
use Illuminate\Contracts\View\View;
use Statamic\Widgets\Widget;
use Throwable;

class VisitorStats extends Widget
{
    protected static $title = 'Website visitors';

    /**
     * Visitors today, this week and this month, with the last 14 days.
     */
    public function html(): View
    {
        try {
            $summary = app(VisitorCounter::class)->summary();
        } catch (Throwable) {
            $summary = null;
        }

        return view('widgets.visitor_stats', ['summary' => $summary]);
    }
}
