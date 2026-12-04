<?php

namespace App\Support;

/**
 * Reads the job objects LaraJobs embeds in its homepage.
 *
 * The public RSS feed only carries a headline and a link; the homepage ships
 * the full structured record (company, country, remote-worldwide flag, skills)
 * as JSON. One request gives the whole board, which keeps the radar to a
 * single call per run.
 */
final class LaraJobsFeed
{
    /**
     * @return list<array{title:string,company:string,location:string,url:string,posted:?string,tags:string,details:string,text:string}>
     */
    public static function extract(string $html, string $base = 'https://larajobs.com'): array
    {
        $out = [];
        $seen = [];
        $offset = 0;

        while (($start = strpos($html, '{"id":"', $offset)) !== false) {
            $end = self::objectEnd($html, $start);
            if ($end === null) break;

            $raw = substr($html, $start, $end - $start);
            $offset = $end;

            $job = json_decode($raw, true);
            if (!is_array($job) || empty($job['title'])) continue;
            if (!array_key_exists('remoteWorldwide', $job) && empty($job['locations'])) continue;

            $id = (string)($job['id'] ?? $job['title']);
            if (isset($seen[$id])) continue;
            $seen[$id] = true;

            $locations = self::locations($job['locations'] ?? []);
            $location = '';
            if (!empty($job['remoteWorldwide'])) {
                $location = 'Worldwide';
            } elseif (self::mentionsAfrica($locations)) {
                // A country list that includes Nigeria is a yes; keep the
                // shortlist honest rather than listing every allowed country.
                $location = 'Nigeria';
            } elseif ($locations) {
                $location = implode(' / ', array_slice($locations, 0, 6));
            }

            $details = trim((string)($job['detailsUrl'] ?? ''));
            $url = $details !== '' ? rtrim($base, '/') . '/' . ltrim($details, '/') : '';

            $out[] = [
                'title' => trim((string)$job['title']),
                'company' => trim((string)($job['company'] ?? '')),
                'location' => $location,
                'url' => $url,
                'posted' => self::iso((string)($job['postedOn'] ?? '')),
                'tags' => self::tags($job),
                'details' => $url,
                'text' => '',
            ];
        }

        return $out;
    }

    /** End offset (exclusive) of the JSON object that starts at $start. */
    private static function objectEnd(string $html, int $start): ?int
    {
        $depth = 0;
        $inString = false;
        $escaped = false;
        $len = strlen($html);

        for ($i = $start; $i < $len; $i++) {
            $char = $html[$i];

            if ($inString) {
                if ($escaped) {
                    $escaped = false;
                } elseif ($char === '\\') {
                    $escaped = true;
                } elseif ($char === '"') {
                    $inString = false;
                }
                continue;
            }

            if ($char === '"') {
                $inString = true;
            } elseif ($char === '{') {
                $depth++;
            } elseif ($char === '}') {
                $depth--;
                if ($depth === 0) return $i + 1;
            }
        }

        return null;
    }

    /** @return list<string> */
    private static function locations($raw): array
    {
        $out = [];
        foreach ((array)$raw as $loc) {
            if (!is_array($loc)) continue;
            $label = trim((string)($loc['label'] ?? ''));
            $country = trim((string)($loc['country'] ?? ''));
            $value = $label !== '' ? $label : $country;
            if ($value !== '') $out[] = $value;
        }

        return array_values(array_unique($out));
    }

    /** @param list<string> $locations */
    private static function mentionsAfrica(array $locations): bool
    {
        return (bool)preg_match('/\b(?:nigeria|africa|emea|sub[\s-]?saharan)\b/i', implode(' ', $locations));
    }

    private static function tags(array $job): string
    {
        $tags = [];
        foreach (['skills', 'intents'] as $key) {
            foreach ((array)($job[$key] ?? []) as $item) {
                if (is_array($item) && !empty($item['label'])) $tags[] = trim((string)$item['label']);
            }
        }

        return implode(', ', array_values(array_unique(array_filter($tags))));
    }

    private static function iso(string $date): ?string
    {
        if ($date === '') return null;
        // postedOn is a calendar date, not an instant; keep it at UTC midnight.
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) return $date . 'T00:00:00.000Z';

        try {
            return (new \DateTimeImmutable($date))
                ->setTimezone(new \DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s.000\Z');
        } catch (\Exception $e) {
            return null;
        }
    }
}
