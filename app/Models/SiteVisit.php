<?php

namespace App\Models;

use Database\Factories\SiteVisitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One visitor on one day. The visitor is a keyed hash of the day, IP address
 * and browser, so no IP address is stored (only the country it belongs to) and the same person cannot be
 * followed from one day to the next.
 *
 * @property Carbon $visited_on
 * @property string $visitor_hash
 * @property int $page_views
 * @property string|null $country
 */
class SiteVisit extends Model
{
    /** @use HasFactory<SiteVisitFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = ['visited_on', 'visitor_hash', 'country', 'page_views'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'visited_on' => 'date',
            'page_views' => 'integer',
        ];
    }
}
