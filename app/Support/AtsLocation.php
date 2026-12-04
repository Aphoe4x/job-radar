<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

/**
 * Reads the location off the page where the application actually lives.
 *
 * Feed location fields are unreliable: WordPress Jobs shows a bare "Remote"
 * even when the employer's ATS says "Portland, Oregon, United States". The
 * apply page is the employer's own statement, so it is worth one request.
 *
 * Only known applicant-tracking systems are followed, and only structured
 * location data (JSON-LD, an embedded `location` field, or the header block of
 * the page) is trusted. A country named in a paragraph of boilerplate is not
 * enough to drop a role.
 */
final class AtsLocation
{
    private const UA = 'Mozilla/5.0 (compatible; job-radar/1.0)';

    /** Applicant-tracking systems with a stable, server-rendered location. */
    private const HOSTS = [
        'ashbyhq.com',
        'greenhouse.io',
        'lever.co',
        'workable.com',
        'careers-page.com',
        'bamboohr.com',
        'recruitee.com',
        'personio.de',
        'smartrecruiters.com',
        'myworkdayjobs.com',
        'jobvite.com',
        'teamtailor.com',
        'breezy.hr',
        'applytojob.com',
        'workatastartup.com',
        'rippling-ats.com',
        'wellfound.com',
        'larajobs.com',
    ];

    private const COUNTRIES = 'United States|USA|U\.S\.|Canada|United Kingdom|UK|Ireland|Germany|France|Spain|Netherlands|Poland|Portugal|India|Brazil|Mexico|Argentina|Colombia|Chile|Peru|Kenya|South Africa|Nigeria|Egypt|Israel|Turkey|Singapore|Japan|Philippines|Indonesia|Vietnam|Pakistan|Bangladesh|Australia|New Zealand';

    public function isAts(string $url): bool
    {
        return self::hostIsAts((string)parse_url($url, PHP_URL_HOST));
    }

    /**
     * Fetch the posting (or its ATS page) and return a location string.
     * Null means "the page did not say" — callers treat that as unknown.
     */
    public function sniff(string $url): ?string
    {
        if ($this->isAts($url)) {
            $html = $this->get($url);

            return $html === null ? null : self::extract($html);
        }

        $html = $this->get($url);
        if ($html === null) return null;

        $link = self::findAtsLink($html, $url);
        if ($link === null) return null;

        $ats = $this->get($link);

        return $ats === null ? null : self::extract($ats);
    }

    /**
     * Pull a location out of an ATS page. Pure function, unit-tested.
     */
    public static function extract(string $html): ?string
    {
        if (trim($html) === '') return null;

        // 1. schema.org JobPosting.
        if (preg_match_all('/<script[^>]+type=["\']application\/ld\+json["\'][^>]*>([\s\S]*?)<\/script>/i', $html, $blocks)) {
            foreach ($blocks[1] as $json) {
                $data = json_decode(trim($json), true);
                $place = self::jsonLdLocation($data);
                if ($place !== null) return $place;
            }
        }

        // 2. LaraJobs embeds the structured country list and a worldwide flag.
        if (preg_match('/"remoteWorldwide"\s*:\s*true/i', $html)) {
            return 'Worldwide';
        }
        if (preg_match('/"locations"\s*:\s*\[([\s\S]{0,6000}?)\]/i', $html, $lm)) {
            if (preg_match('/"label"\s*:\s*"([^"]*(?:Nigeria|Africa)[^"]*)"/i', $lm[1], $nm)) {
                return self::clean($nm[1]);
            }
            if (preg_match_all('/"label"\s*:\s*"([^"<>]{2,80})"/i', $lm[1], $labels)) {
                $places = array_values(array_unique(array_map(fn ($v) => self::clean($v), $labels[1])));
                if ($places) return implode(' / ', array_slice($places, 0, 8));
            }
        }

        // 3. Embedded state: Ashby's locationName, or a generic location field.
        foreach (['locationName', 'location'] as $key) {
            if (!preg_match('/"' . $key . '"\s*:\s*"([^"<>]{2,80})"/i', $html, $m)) continue;
            $place = self::clean($m[1]);
            if (self::looksLikePlace($place)) return $place;
        }

        // 4. The header block of the page: a location on its own line.
        $text = self::text($html);
        foreach (array_slice(preg_split('/\n+/', $text) ?: [], 0, 120) as $line) {
            $place = self::placeLine(trim($line));
            if ($place !== null) return $place;
        }

        // 5. Inline layouts: only the first 300 characters count as the header.
        $head = mb_substr($text, 0, 300);
        if (preg_match('/([A-Z][A-Za-z.\'-]+(?:\s+[A-Z][A-Za-z.\'-]+){0,2}),\s*(?:([A-Z]{2}),\s*)?(' . self::COUNTRIES . ')\b/', $head, $m)) {
            return self::clean(implode(', ', array_filter([$m[1], $m[2] ?? '', $m[3] ?? ''])));
        }

        return null;
    }

    /**
     * Find the first outbound link to a known ATS on a posting page.
     */
    public static function findAtsLink(string $html, string $baseUrl): ?string
    {
        if (!preg_match_all('/href=["\']([^"\']{8,500})["\']/i', $html, $m)) return null;

        $base = parse_url($baseUrl);
        foreach ($m[1] as $href) {
            $href = html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8');

            if (str_starts_with($href, '//')) {
                $href = 'https:' . $href;
            } elseif (str_starts_with($href, '/')) {
                if (empty($base['scheme']) || empty($base['host'])) continue;
                $href = $base['scheme'] . '://' . $base['host'] . $href;
            }

            if (!preg_match('#^https?://#i', $href)) continue;
            if (self::hostIsAts((string)parse_url($href, PHP_URL_HOST))) return $href;
        }

        return null;
    }

    private static function hostIsAts(?string $host): bool
    {
        $host = strtolower((string)$host);
        if ($host === '') return false;

        foreach (self::HOSTS as $known) {
            if ($host === $known || str_ends_with($host, '.' . $known)) return true;
        }

        return false;
    }

    /** Walk JSON-LD until a jobLocation with an address appears. */
    private static function jsonLdLocation($data): ?string
    {
        if (!is_array($data)) return null;

        if (isset($data['jobLocation'])) {
            $locations = is_array($data['jobLocation']) && array_is_list($data['jobLocation'])
                ? $data['jobLocation']
                : [$data['jobLocation']];

            foreach ($locations as $loc) {
                $place = self::placeFromAddress($loc);
                if ($place !== null) return $place;
            }
        }

        foreach ($data as $value) {
            if (!is_array($value)) continue;
            $place = self::jsonLdLocation($value);
            if ($place !== null) return $place;
        }

        return null;
    }

    private static function placeFromAddress($loc): ?string
    {
        if (!is_array($loc)) return null;
        if (isset($loc['address']) && is_array($loc['address'])) $loc = $loc['address'];

        $parts = array_filter([
            self::scalar($loc['addressLocality'] ?? null),
            self::scalar($loc['addressRegion'] ?? null),
            self::scalar($loc['addressCountry'] ?? null),
        ]);

        if (!$parts) return null;

        $place = self::clean(implode(', ', array_map(fn ($p) => (string)$p, $parts)));

        return self::looksLikePlace($place) ? $place : null;
    }

    private static function scalar($value): ?string
    {
        if (is_string($value) || is_numeric($value)) return (string)$value;

        return null;
    }

    private static function placeLine(string $line): ?string
    {
        if ($line === '' || mb_strlen($line) > 70) return null;

        if (!preg_match('/^([A-Z][A-Za-z.\'-]+(?:\s+[A-Z][A-Za-z.\'-]+){0,3}),\s*(?:([A-Z]{2}|[A-Z][A-Za-z.\'-]+(?:\s+[A-Z][A-Za-z.\'-]+)?),\s*)?(' . self::COUNTRIES . ')$/', $line, $m)) {
            return null;
        }

        return self::clean(implode(', ', array_filter([$m[1], $m[2] ?? '', $m[3] ?? ''])));
    }

    private static function looksLikePlace(string $value): bool
    {
        if (trim($value) === '') return false;

        return (bool)preg_match('/\b(?:' . self::COUNTRIES . '|remote|worldwide|global|anywhere|emea|africa|europe|latam|asia)\b|,\s*[A-Z]{2}\b/i', $value);
    }

    private static function clean(string $value): string
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = str_replace("\u{00A0}", ' ', $value);

        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    private static function text(string $html): string
    {
        $html = preg_replace('/<script[\s\S]*?<\/script>/i', ' ', $html) ?? $html;
        $html = preg_replace('/<style[\s\S]*?<\/style>/i', ' ', $html) ?? $html;
        $html = preg_replace('/<br\s*\/?>/i', "\n", $html) ?? $html;
        $html = preg_replace('/<\/(?:p|div|li|h[1-6]|section|header|footer|td|tr|ul|ol)>/i', "\n", $html) ?? $html;
        $html = preg_replace('/<[^>]+>/', ' ', $html) ?? $html;
        $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $html = str_replace("\u{00A0}", ' ', $html);
        $html = preg_replace('/[ \t]+/u', ' ', $html) ?? $html;
        $html = preg_replace('/\n[ \t]*\n+/', "\n", $html) ?? $html;

        return trim((string)$html);
    }

    private function get(string $url): ?string
    {
        try {
            $res = Http::timeout(12)->withHeaders(['User-Agent' => self::UA])->get($url);
        } catch (\Throwable $err) {
            return null;
        }

        return $res->ok() ? $res->body() : null;
    }
}
