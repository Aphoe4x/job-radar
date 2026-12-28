<?php

namespace App\Support;

/**
 * Normalizers for public company job-board APIs (Greenhouse, Lever, Ashby).
 *
 * Each board aggregates one employer's own postings, so a short company
 * list already covers thousands of live roles. These methods are pure
 * array-in/array-out transforms so they can be unit-tested with fixtures
 * and no network access.
 */
final class Boards
{
    /** Greenhouse board tokens that returned postings when probed, token => display name. */
    public const GREENHOUSE = [
        'gitlab' => 'GitLab',
        'canonical' => 'Canonical',
        'databricks' => 'Databricks',
        'figma' => 'Figma',
        'vercel' => 'Vercel',
        'mercury' => 'Mercury',
        'duolingo' => 'Duolingo',
        'airtable' => 'Airtable',
        'ramp' => 'Ramp',
        'algolia' => 'Algolia',
        'asana' => 'Asana',
        'brex' => 'Brex',
        'buildkite' => 'Buildkite',
        'circleci' => 'CircleCI',
        'cloudflare' => 'Cloudflare',
        'cockroachlabs' => 'Cockroach Labs',
        'coinbase' => 'Coinbase',
        'contentful' => 'Contentful',
        'datadog' => 'Datadog',
        'descope' => 'Descope',
        'discord' => 'Discord',
        'elastic' => 'Elastic',
        'fastly' => 'Fastly',
        'fivetran' => 'Fivetran',
        'intercom' => 'Intercom',
        'launchdarkly' => 'LaunchDarkly',
        'mixpanel' => 'Mixpanel',
        'mongodb' => 'MongoDB',
        'netlify' => 'Netlify',
        'pagerduty' => 'PagerDuty',
        'planetscale' => 'PlanetScale',
        'robinhood' => 'Robinhood',
        'samsara' => 'Samsara',
        'scaleai' => 'Scale AI',
        'socket' => 'Socket',
        'stackblitz' => 'StackBlitz',
        'stripe' => 'Stripe',
        'twilio' => 'Twilio',
    ];

    /** Lever company slugs that returned postings when probed, slug => display name. */
    public const LEVER = [
        'palantir' => 'Palantir',
        'rover' => 'Rover',
        'angellist' => 'AngelList',
        'kavak' => 'Kavak',
        'veeva' => 'Veeva',
    ];

    /** Ashby job-board names that returned postings when probed, name => display name. */
    public const ASHBY = [
        'mastra' => 'Mastra',
        'perplexity' => 'Perplexity',
        'notion' => 'Notion',
        'linear' => 'Linear',
        'ramp' => 'Ramp',
        'replit' => 'Replit',
        'cohere' => 'Cohere',
        'openai' => 'OpenAI',
        'elevenlabs' => 'ElevenLabs',
        'supabase' => 'Supabase',
        'airwallex' => 'Airwallex',
        'alchemy' => 'Alchemy',
        'anyscale' => 'Anyscale',
        'baseten' => 'Baseten',
        'composio' => 'Composio',
        'deepgram' => 'Deepgram',
        'doppler' => 'Doppler',
        'evervault' => 'Evervault',
        'fireworks' => 'Fireworks AI',
        'harbor' => 'Harbor',
        'hex' => 'Hex',
        'lovable' => 'Lovable',
        'magic' => 'Magic',
        'mercor' => 'Mercor',
        'modal' => 'Modal',
        'motherduck' => 'MotherDuck',
        'ollama' => 'Ollama',
        'openrouter' => 'OpenRouter',
        'padlet' => 'Padlet',
        'pinecone' => 'Pinecone',
        'plane' => 'Plane',
        'poolside' => 'Poolside',
        'posthog' => 'PostHog',
        'runway' => 'Runway',
        'sierra' => 'Sierra',
        'stealth' => 'Stealth',
        'subtotal' => 'Subtotal',
        'traversal' => 'Traversal',
        'unstructured' => 'Unstructured',
        'vanta' => 'Vanta',
        'watershed' => 'Watershed',
        'zilliz' => 'Zilliz',
        'zip' => 'Zip',
    ];

    private const MAX_TEXT = 8000;

    /**
     * Normalize one Greenhouse board payload
     * (GET /v1/boards/{token}/jobs?content=true) into radar job arrays.
     */
    public static function greenhouse(array $payload, string $fallbackCompany): array
    {
        $jobs = $payload['jobs'] ?? [];
        if (!is_array($jobs)) {
            return [];
        }

        $out = [];
        foreach ($jobs as $job) {
            if (!is_array($job)) {
                continue;
            }
            $company = trim((string)($job['company_name'] ?? '')) ?: $fallbackCompany;
            $tags = [];
            foreach (($job['departments'] ?? []) as $dept) {
                if (is_array($dept) && ($dept['name'] ?? '') !== '') {
                    $tags[] = (string)$dept['name'];
                }
            }
            $out[] = [
                'source' => $company,
                'title' => trim((string)($job['title'] ?? '')),
                'company' => $company,
                'location' => trim((string)($job['location']['name'] ?? '')),
                'url' => trim((string)($job['absolute_url'] ?? '')),
                'posted' => $job['updated_at'] ?? null,
                'tags' => implode(', ', $tags),
                'text' => self::cleanText(html_entity_decode((string)($job['content'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                'salary' => '',
                'hq' => '',
            ];
        }

        return $out;
    }

    /**
     * Normalize one Lever postings payload
     * (GET /v0/postings/{slug}?mode=json) into radar job arrays.
     */
    public static function lever(array $payload, string $company): array
    {
        $out = [];
        foreach ($payload as $job) {
            if (!is_array($job)) {
                continue;
            }
            $categories = is_array($job['categories'] ?? null) ? $job['categories'] : [];
            $tags = array_filter([
                trim((string)($categories['team'] ?? '')),
                trim((string)($categories['department'] ?? '')),
                trim((string)($categories['commitment'] ?? '')),
            ]);
            $createdAt = isset($job['createdAt']) ? (int)$job['createdAt'] : 0;
            $out[] = [
                'source' => $company,
                'title' => trim((string)($job['text'] ?? '')),
                'company' => $company,
                'location' => trim((string)($categories['location'] ?? '')),
                'url' => trim((string)($job['hostedUrl'] ?? $job['applyUrl'] ?? '')),
                'posted' => $createdAt > 0 ? gmdate('c', intdiv($createdAt, 1000)) : null,
                'tags' => implode(', ', $tags),
                'text' => self::cleanText((string)($job['descriptionPlain'] ?? $job['description'] ?? '')),
                'salary' => '',
                'hq' => '',
            ];
        }

        return $out;
    }

    /**
     * Normalize one Ashby job-board payload
     * (GET /posting-api/job-board/{name}) into radar job arrays.
     */
    public static function ashby(array $payload, string $company): array
    {
        $jobs = $payload['jobs'] ?? [];
        if (!is_array($jobs)) {
            return [];
        }

        $out = [];
        foreach ($jobs as $job) {
            if (!is_array($job)) {
                continue;
            }
            $tags = array_filter([
                trim((string)($job['team'] ?? '')),
                trim((string)($job['department'] ?? '')),
                trim((string)($job['employmentType'] ?? '')),
            ]);
            $out[] = [
                'source' => $company,
                'title' => trim((string)($job['title'] ?? '')),
                'company' => $company,
                'location' => trim((string)($job['location'] ?? '')),
                'url' => trim((string)($job['jobUrl'] ?? $job['applyUrl'] ?? '')),
                'posted' => $job['publishedAt'] ?? null,
                'tags' => implode(', ', $tags),
                'text' => self::cleanText((string)($job['descriptionPlain'] ?? $job['descriptionHtml'] ?? '')),
                'salary' => '',
                'hq' => '',
            ];
        }

        return $out;
    }

    private static function cleanText(string $html): string
    {
        $text = strip_tags($html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/', ' ', $text) ?? $text;

        return substr(trim($text), 0, self::MAX_TEXT);
    }
}
