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
}
