<?php

namespace App\Console\Commands;

use App\Support\CountryLookup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Throwable;

class UpdateVisitorCountries extends Command
{
    /**
     * @var string
     */
    protected $signature = 'visitors:update-countries
                            {--file= : Build from a downloaded DB-IP country CSV (.csv or .csv.gz) instead of downloading}';

    /**
     * @var string
     */
    protected $description = 'Download this month\'s free DB-IP country database used to show visitor countries';

    public function handle(CountryLookup $lookup): int
    {
        $file = $this->option('file');
        $temporary = null;

        try {
            if (! $file) {
                $month = now()->format('Y-m');
                $url = "https://download.db-ip.com/free/dbip-country-lite-{$month}.csv.gz";
                $temporary = storage_path("app/dbip-country-lite-{$month}.csv.gz");
                File::ensureDirectoryExists(dirname($temporary));

                $this->info("Downloading {$url}");
                Http::timeout(300)->sink($temporary)->get($url)->throw();
                $file = $temporary;
            }

            $counts = $lookup->build($file);
        } catch (Throwable $exception) {
            $this->error('Countries not updated: '.$exception->getMessage());

            return self::FAILURE;
        } finally {
            if ($temporary) {
                File::delete($temporary);
            }
        }

        $this->info(sprintf('Countries updated: %s IPv4 and %s IPv6 ranges.', number_format($counts['v4']), number_format($counts['v6'])));

        return self::SUCCESS;
    }
}
