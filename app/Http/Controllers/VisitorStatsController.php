<?php

namespace App\Http\Controllers;

use App\Support\VisitorCounter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Statamic\Facades\GlobalSet;
use Throwable;

class VisitorStatsController extends Controller
{
    /**
     * The live figures of the public Website Traffic section, polled by
     * hmxtech-visitors.js. Each poll keeps the reader counted as online.
     * Not found while the section is switched off in the control panel.
     */
    public function __invoke(Request $request, VisitorCounter $counter): JsonResponse
    {
        abort_unless($this->sectionIsShown(), 404);

        $counter->ping($request);

        try {
            $figures = $counter->liveFigures();
        } catch (Throwable) {
            abort(503);
        }

        return response()
            ->json([...$figures, 'updated_at' => now()->toIso8601String()])
            ->header('Cache-Control', 'no-store');
    }

    protected function sectionIsShown(): bool
    {
        return (bool) GlobalSet::findByHandle('site_footer')?->inDefaultSite()?->get('show_visitor_panel');
    }
}
