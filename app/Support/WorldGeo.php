<?php

namespace App\Support;

/**
 * Read-only world reference data (countries, commercial airports) loaded from database/data.
 *
 * Sources: OurAirports (public domain), mledoze/countries (ODbL), Passport Index dataset (MIT).
 */
class WorldGeo
{
    /** Common English / travel-query words that also happen to be airport city names. */
    private const CITY_STOPWORDS = [
        'nice', 'male', 'split', 'sale', 'mobile', 'best', 'hope', 'page', 'bath', 'deal', 'beach', 'city',
        'family', 'visa', 'cheap', 'trip', 'trips', 'days', 'day', 'nights', 'night', 'weekend', 'budget',
        'passport', 'passports', 'from', 'with', 'under', 'direct', 'nonstop', 'good', 'home', 'march', 'may',
        'june', 'july', 'august', 'eagle', 'victoria', 'independence', 'liberal', 'price', 'union', 'mountain',
        'mountains', 'halal', 'island', 'islands', 'resort', 'sea', 'nature', 'snow', 'adults', 'adult', 'kids',
        'child', 'children', 'couple', 'solo', 'free', 'arrival', 'evisa', 'cool', 'warm', 'hot', 'sun', 'sunny',
        'long', 'short', 'big', 'small', 'new', 'old', 'north', 'south', 'east', 'west', 'central', 'grand',
        'great', 'lake', 'river', 'port', 'bay', 'fort', 'saint', 'santa', 'san', 'gold', 'coast', 'palm',
        'springs', 'falls', 'rock', 'hill', 'valley', 'green', 'white', 'black', 'red', 'blue', 'paradise',
        'somewhere', 'anywhere', 'place', 'places', 'country', 'countries', 'trip', 'holiday', 'holidays',
        'vacation', 'flight', 'flights', 'go', 'fly', 'travel', 'visit', 'can', 'want', 'need', 'please',
        'show', 'find', 'me', 'my', 'wife', 'husband', 'friends', 'friend', 'and', 'the', 'for', 'off',
        'next', 'this', 'month', 'year', 'aed', 'usd', 'inr', 'gbp', 'eur', 'dhs', 'dirhams', 'only', 'any',
        'all', 'tour', 'tours', 'esim', 'hotel', 'hotels', 'food', 'culture', 'shopping', 'nightlife', 'safe',
        'quick', 'escape', 'getaway', 'break', 'relax', 'party', 'love', 'honeymoon', 'kenya', 'man', 'bar',
        'orange', 'mission', 'hilo', 'van', 'guam', 'hamilton', 'march', 'state', 'college', 'center', 'centre',
    ];

    /** @var array<int, array<string, mixed>>|null */
    private static ?array $countries = null;

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $countriesByCode = null;

    /** @var array<string, string>|null name/alias (lowercase) => ISO2 */
    private static ?array $countryNameIndex = null;

    /** @var array<string, string>|null demonym (lowercase) => ISO2 */
    private static ?array $demonymIndex = null;

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $airports = null;

    /** @var array<string, string>|null city key (lowercase) => IATA */
    private static ?array $cityIndex = null;

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function countries(): array
    {
        if (self::$countries === null) {
            $path = database_path('data/world_countries.json');
            $decoded = is_file($path) ? json_decode((string) file_get_contents($path), true) : [];
            self::$countries = is_array($decoded) ? $decoded : [];
        }

        return self::$countries;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function country(string $iso2): ?array
    {
        if (self::$countriesByCode === null) {
            self::$countriesByCode = [];
            foreach (self::countries() as $c) {
                self::$countriesByCode[$c['code']] = $c;
            }
        }

        return self::$countriesByCode[strtoupper($iso2)] ?? null;
    }

    public static function primaryIata(string $iso2): ?string
    {
        $iata = self::country($iso2)['primary_iata'] ?? null;

        return is_string($iata) && $iata !== '' ? $iata : null;
    }

    /**
     * @return array<string, array<string, mixed>> keyed by IATA
     */
    public static function airports(): array
    {
        if (self::$airports === null) {
            self::$airports = [];
            $path = database_path('data/world_airports.csv');
            if (is_file($path) && ($fh = fopen($path, 'r')) !== false) {
                $header = fgetcsv($fh, escape: '\\');
                while (($row = fgetcsv($fh, escape: '\\')) !== false) {
                    if ($header === false || count($row) !== count($header)) {
                        continue;
                    }
                    $a = array_combine($header, array_map('trim', $row));
                    self::$airports[$a['iata']] = $a;
                }
                fclose($fh);
            }
        }

        return self::$airports;
    }

    /**
     * @return array<string, string>
     */
    public static function countryNameIndex(): array
    {
        if (self::$countryNameIndex === null) {
            self::$countryNameIndex = [];
            foreach (self::countries() as $c) {
                foreach ([$c['name'], ...($c['names'] ?? [])] as $name) {
                    $key = self::normalize((string) $name);
                    if (strlen($key) >= 4 && ! isset(self::$countryNameIndex[$key])) {
                        self::$countryNameIndex[$key] = $c['code'];
                    }
                }
            }
            // Common short / colloquial names not covered by the dataset
            foreach ([
                'usa' => 'US', 'america' => 'US', 'uk' => 'GB', 'england' => 'GB', 'scotland' => 'GB',
                'wales' => 'GB', 'britain' => 'GB', 'uae' => 'AE', 'ksa' => 'SA', 'holland' => 'NL',
                'czech republic' => 'CZ', 'south korea' => 'KR', 'korea' => 'KR', 'north korea' => 'KP',
                'russia' => 'RU', 'vietnam' => 'VN', 'laos' => 'LA', 'burma' => 'MM', 'ivory coast' => 'CI',
                'turkiye' => 'TR', 'zimbabwe' => 'ZW', 'congo' => 'CG', 'drc' => 'CD', 'bosnia' => 'BA',
                'macedonia' => 'MK', 'tanzania' => 'TZ', 'iran' => 'IR', 'syria' => 'SY', 'taiwan' => 'TW',
                'hong kong' => 'HK', 'macau' => 'MO', 'macao' => 'MO', 'palestine' => 'PS', 'vatican' => 'VA',
                'bolivia' => 'BO', 'venezuela' => 'VE', 'moldova' => 'MD', 'brunei' => 'BN', 'cape verde' => 'CV',
                'east timor' => 'TL', 'swaziland' => 'SZ', 'eswatini' => 'SZ',
            ] as $alias => $code) {
                self::$countryNameIndex[$alias] = $code;
            }
        }

        return self::$countryNameIndex;
    }

    /**
     * @return array<string, string>
     */
    public static function demonymIndex(): array
    {
        if (self::$demonymIndex === null) {
            // Demonyms shared with a territory or smaller state resolve to the passport travelers normally mean.
            self::$demonymIndex = ['american' => 'US', 'dutch' => 'NL', 'dominican' => 'DO'];
            foreach (self::countries() as $c) {
                foreach ($c['demonyms'] ?? [] as $d) {
                    $key = self::normalize((string) $d);
                    if ($key !== '' && ! isset(self::$demonymIndex[$key])) {
                        self::$demonymIndex[$key] = $c['code'];
                    }
                }
            }
        }

        return self::$demonymIndex;
    }

    /**
     * City keys from airport municipality + airport name (minus generic words). Large airports win ties.
     *
     * @return array<string, string>
     */
    public static function cityIndex(): array
    {
        if (self::$cityIndex === null) {
            $candidates = [];
            $primaries = [];
            foreach (self::countries() as $c) {
                if (! empty($c['primary_iata'])) {
                    $primaries[$c['primary_iata']] = true;
                }
            }

            foreach (self::airports() as $iata => $a) {
                $rank = ($a['type'] === 'large' ? 0 : 10) + (isset($primaries[$iata]) ? 0 : 1);
                $keys = [self::normalize($a['city'])];

                $nameKey = self::normalize((string) preg_replace(
                    '/\b(international|intl|regional|national|domestic|airport|airfield|aerodrome|airbase|air base|field|municipal|county|metropolitan)\b/i',
                    ' ',
                    $a['name']
                ));
                if ($nameKey !== '') {
                    $keys[] = $nameKey;
                }
                // "Newcastle upon Tyne" -> "newcastle"
                $firstWord = explode(' ', self::normalize($a['city']))[0] ?? '';
                if ($a['type'] === 'large' && strlen($firstWord) >= 6) {
                    $keys[] = $firstWord;
                }

                foreach (array_unique($keys) as $key) {
                    if (strlen($key) < 4 || in_array($key, self::CITY_STOPWORDS, true)) {
                        continue;
                    }
                    if (! isset($candidates[$key]) || $rank < $candidates[$key][0]) {
                        $candidates[$key] = [$rank, $iata];
                    }
                }
            }

            self::$cityIndex = array_map(static fn (array $c): string => $c[1], $candidates);
        }

        return self::$cityIndex;
    }

    public static function countryCodeForName(string $text): ?string
    {
        $key = self::normalize($text);

        return self::countryNameIndex()[$key] ?? null;
    }

    /**
     * Find a destination (country and optional airport) mentioned anywhere in free text.
     * Order: exact country name -> exact city/airport name -> typo-tolerant country name.
     *
     * @param  array<int, string>  $excludeCountries
     * @return array{0: string, 1: ?string}|null
     */
    public static function findDestination(string $text, array $excludeCountries = []): ?array
    {
        $tokens = array_values(array_filter(explode(' ', self::normalize($text)), static fn (string $t): bool => $t !== ''));
        if ($tokens === []) {
            return null;
        }
        $exclude = array_flip(array_map('strtoupper', $excludeCountries));
        $countryIndex = self::countryNameIndex();
        $demonyms = self::demonymIndex();

        // 1. Exact country names (longest n-gram first)
        foreach (self::ngrams($tokens, 4) as $gram) {
            $code = $countryIndex[$gram] ?? null;
            if ($code !== null && ! isset($exclude[$code])) {
                return [$code, null];
            }
        }

        // 2. Exact city / airport names (also collapsed: "new castle" -> "newcastle")
        $cityIndex = self::cityIndex();
        $airports = self::airports();
        foreach (self::ngrams($tokens, 3) as $gram) {
            foreach ([$gram, str_replace(' ', '', $gram)] as $key) {
                if (in_array($key, self::CITY_STOPWORDS, true) || isset($demonyms[$key])) {
                    continue;
                }
                $iata = $cityIndex[$key] ?? null;
                if ($iata !== null) {
                    $code = $airports[$iata]['country_code'] ?? null;
                    if ($code !== null && ! isset($exclude[$code])) {
                        return [$code, $iata];
                    }
                }
            }
        }

        // 3. Typo-tolerant country names ("zimbwabe", "new zeland", "philipines")
        $best = null;
        foreach (self::ngrams($tokens, 2) as $gram) {
            $len = strlen($gram);
            if ($len < 6 || isset($demonyms[$gram]) || in_array($gram, self::CITY_STOPWORDS, true)) {
                continue;
            }
            $maxDistance = $len >= 8 ? 2 : 1;
            foreach ($countryIndex as $name => $code) {
                if (isset($exclude[$code]) || abs(strlen($name) - $len) > $maxDistance || strlen($name) < 6) {
                    continue;
                }
                $d = levenshtein($gram, $name);
                if ($d <= $maxDistance && ($best === null || $d < $best[0])) {
                    $best = [$d, $code];
                }
            }
        }

        return $best !== null ? [$best[1], null] : null;
    }

    public static function normalize(string $text): string
    {
        $ascii = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) : $text;
        $lower = strtolower($ascii !== '' ? $ascii : $text);
        $clean = (string) preg_replace('/[^a-z\s]+/', ' ', $lower);

        return trim((string) preg_replace('/\s+/', ' ', $clean));
    }

    /**
     * @param  array<int, string>  $tokens
     * @return array<int, string> longest n-grams first
     */
    private static function ngrams(array $tokens, int $maxN): array
    {
        $grams = [];
        for ($n = min($maxN, count($tokens)); $n >= 1; $n--) {
            for ($i = 0; $i + $n <= count($tokens); $i++) {
                $grams[] = implode(' ', array_slice($tokens, $i, $n));
            }
        }

        return $grams;
    }
}
