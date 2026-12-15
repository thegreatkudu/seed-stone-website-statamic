<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Finds the country of an IP address in a local copy of the DB-IP
 * "IP to Country Lite" database (CC BY 4.0, https://db-ip.com), so no
 * visitor address is sent anywhere.
 *
 * The database is kept as two sorted files of range starts, searched by
 * binary search straight from disk:
 *  - countries-v4.bin: 4-byte start address + 2-letter country code;
 *  - countries-v6.bin: first 8 bytes (the /64 network) + country code.
 */
class CountryLookup
{
    protected const V4_RECORD = 6;

    protected const V6_RECORD = 10;

    /** @var array<string, resource|false> */
    protected array $handles = [];

    /** @var array<string, string>|null */
    protected ?array $names = null;

    public function __construct(protected ?string $directory = null)
    {
        $this->directory ??= resource_path('geoip');
    }

    /**
     * The 2-letter country code for an IP address, or null when unknown
     * (private and reserved addresses, or no database).
     */
    public function country(?string $ip): ?string
    {
        if ($ip === null || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        $packed = inet_pton($ip);

        if (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            $packed = substr($packed, 12);
        }

        $code = strlen($packed) === 4
            ? $this->search('countries-v4.bin', self::V4_RECORD, $packed)
            : $this->search('countries-v6.bin', self::V6_RECORD, substr($packed, 0, 8));

        return ($code === null || $code === 'ZZ') ? null : $code;
    }

    /**
     * The English name of a country code, e.g. "TZ" => "Tanzania".
     */
    public function name(string $code): string
    {
        $this->names ??= json_decode((string) file_get_contents($this->directory.'/country-names.json'), true) ?: [];

        return $this->names[strtoupper($code)] ?? strtoupper($code);
    }

    /**
     * Rebuild both files from a DB-IP country CSV (plain or .gz). The new
     * files replace the old ones only once they are complete.
     *
     * @return array{v4: int, v6: int}
     */
    public function build(string $csvPath): array
    {
        $input = str_ends_with($csvPath, '.gz') ? gzopen($csvPath, 'rb') : fopen($csvPath, 'rb');

        if ($input === false) {
            throw new RuntimeException("Cannot open {$csvPath}.");
        }

        $targets = ['v4' => $this->directory.'/countries-v4.bin', 'v6' => $this->directory.'/countries-v6.bin'];
        $outputs = ['v4' => fopen($targets['v4'].'.new', 'wb'), 'v6' => fopen($targets['v6'].'.new', 'wb')];
        $counts = ['v4' => 0, 'v6' => 0];
        $lastCode = ['v4' => null, 'v6' => null];
        $lastStart = ['v4' => null, 'v6' => null];

        while (($line = fgets($input)) !== false) {
            $parts = explode(',', trim($line));

            if (count($parts) < 3 || ($start = @inet_pton(trim($parts[0], '"'))) === false) {
                continue;
            }

            $code = strtoupper(substr(trim($parts[2], '"'), 0, 2));

            if (! preg_match('/^[A-Z]{2}$/', $code)) {
                continue;
            }

            $family = strlen($start) === 4 ? 'v4' : 'v6';
            $key = $family === 'v4' ? $start : substr($start, 0, 8);

            if ($code === $lastCode[$family] || $key === $lastStart[$family]) {
                continue;
            }

            fwrite($outputs[$family], $key.$code);
            $lastCode[$family] = $code;
            $lastStart[$family] = $key;
            $counts[$family]++;
        }

        fclose($input);
        array_map('fclose', $outputs);

        if ($counts['v4'] < 1000 || $counts['v6'] < 1000) {
            array_map(fn (string $path) => File::delete($path.'.new'), $targets);

            throw new RuntimeException('That file does not look like the DB-IP country database.');
        }

        foreach ($targets as $family => $path) {
            rename($path.'.new', $path);
            unset($this->handles[basename($path)]);
        }

        return $counts;
    }

    /**
     * The country of the last range starting at or before $key.
     */
    protected function search(string $file, int $recordSize, string $key): ?string
    {
        $handle = $this->handles[$file] ??= @fopen($this->directory.'/'.$file, 'rb');

        if ($handle === false) {
            return null;
        }

        $keySize = $recordSize - 2;
        $low = 0;
        $high = intdiv(fstat($handle)['size'], $recordSize) - 1;
        $found = null;

        while ($low <= $high) {
            $middle = intdiv($low + $high, 2);
            fseek($handle, $middle * $recordSize);
            $record = fread($handle, $recordSize);

            if (strcmp(substr($record, 0, $keySize), $key) <= 0) {
                $found = substr($record, $keySize, 2);
                $low = $middle + 1;
            } else {
                $high = $middle - 1;
            }
        }

        return $found;
    }
}
