<?php

namespace App\Console\Commands;

use App\Support\AtsLocation;
use App\Support\Boards;
use App\Support\LaraJobsFeed;
use App\Support\RegionClassifier;
use App\Support\RoleFit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Free worldwide-remote job radar.
 *
 * Pulls from public, no-key job APIs, keeps only roles a Nigeria-based
 * applicant can realistically take (worldwide / Africa / EMEA or unclear),
 * matches the target role families and levels, then writes:
 *
 *   out/shortlist.md   human-readable, ranked, grouped by role family
 *   out/shortlist.csv  one row per job for spreadsheets
 *   out/all.json       every normalized job, for re-filtering later
 *
 * No API keys, no paid services, no LLM calls.
 *
 * Usage:
 *   php artisan radar
 *   php artisan radar --days 30 --score 40
 */
class RadarCommand extends Command
{
    private const UA = "Mozilla/5.0 (compatible; job-radar/1.0)";

    /**
     * Ordered: the first match wins, so put the most specific family first.
     * A generic title (e.g. "Software Engineer") falls back to scanning the body.
     */
    private const ROLE_PATTERNS = [
        ['wordpress', '/\bwordpress\b|\bwoocommerce\b|\bwp\s?(developer|engineer)\b/i'],
        ['fullstack', '/\bfull[\s-]?stack\b|\bfullstack\b/i'],
        ['ai', '/\b(ai|ml)\b|\bmachine learning\b|\bml\s?engineer\b|\bllm\b|\bgenai\b|\bgenerative ai\b|\bnlp\b|\bdeep learning\b|\bdata scientist\b|\bmlops\b/i'],
        ['frontend', '/\bfront[\s-]?end\b|\bfrontend\b|\breact(\.js)?\b|\bvue(\.js)?\b|\bangular\b|\bsvelte\b|\bnext\.js\b|\bui\s?(engineer|developer)\b/i'],
        ['backend', '/\bback[\s-]?end\b|\bbackend\b|\bnode(\.js)?\b|\bdjango\b|\blaravel\b|\brails\b|\bspring\b|\bgolang\b|\bjava\b|\bpython\b|\bphp\b|\bruby\b|\bc#\b|\.net\b|\bdata engineer\b|\bplatform engineer\b|\bdevops\b|\bsre\b|\bsite reliability\b|\binfrastructure\b|\bcloud engineer\b/i'],
        ['web', '/\bweb\s?(?:designer|developer)\b|\bwebsite\s?(?:designer|developer)\b|\bwebmaster\b|\bwordpress\s?designer\b/i'],
    ];

    /** A real engineering/development title; non-technical titles are dropped even if the body mentions "AI". */
    private const TECH_TITLE = '/\b(engineer|developer|programmer|software|full[\s-]?stack|front[\s-]?end|back[\s-]?end|wordpress|react|node|python|django|laravel|php|rails|golang|rust|ml|machine learning|ai|llm|data engineer|platform|devops|sre|site reliability|cloud|mobile|android|ios|web\s?(?:designer|developer)|website\s?(?:designer|developer)|webmaster)\b/i';

    /** Titles that mention tech but are not hands-on development work (sales, analysts, designers, …). */
    private const EXCLUDE_TITLE = '/\b(support|analyst|instructor|accountant|coordinator|rater|raters|reviewer|reviewers|tester|testers|estimator|controller|recruiter|sales|marketing|marketer|growth|operations|manager|animator|writer|transcri\w*|attorney|nurse|teacher|administrator|audit|trainers?|interviewer|interviewers|specialist|analytics engineer|marketo|hubspot|solutions engineer|services engineer|implementation engineer|forward deployed sales|editor|video|virtual assistant|assistant|customer|success|advocate|evangelist|sourcer|scout|researcher|social media|annotation|annotator|distribution)\b/i';

    /** A country named in the title beats a vague "Anywhere in the World" region field. */
    private const TITLE_REGION_LOCK = '/\b(u\.s\.|usa|us based|us-based|based in the us|united states|canada|colombia|brazil|mexico|argentina|india|pakistan|philippines|uk|united kingdom|europe|emea only|latam|asia|poland|germany|france|spain|portugal|ukraine|israel|australia)\b/i';

    private const SENIOR = '/\bsenior\b|\bsr\.?\b|\blead\b|\bstaff\b|\bprincipal\b|\bhead of\b|\bdirector\b|\bmanager\b|\bvp\b|\bchief\b|\barchitect\b/i';
    private const INTERN = '/\bintern(ship)?\b|\btrainee\b|\bgraduate\s?(program|scheme)?\b|\bworking student\b/i';
    private const JUNIOR = '/\bjunior\b|\bjr\.?\b|\bentry[\s-]?level\b|\bassociate\b|\bnew grad\b|\bfresher\b/i';

    private const FAMILY_ORDER = ['ai', 'fullstack', 'frontend', 'backend', 'wordpress', 'web'];
    private const FAMILY_LABEL = [
        'ai' => 'AI / ML engineering',
        'fullstack' => 'Full-stack',
        'frontend' => 'Frontend',
        'backend' => 'Backend',
        'wordpress' => 'WordPress',
        'web' => 'Web design & development',
    ];
    private const REGION_LABEL = [
        'africa' => 'Africa / Nigeria eligible',
        'worldwide' => 'Worldwide',
        'check' => 'Check region',
        'no' => 'Region locked',
    ];

    protected $signature = 'radar {--days=30} {--score=35}';

    protected $description = 'Free worldwide-remote job radar for Nigeria-based applicants (Remotive, RemoteOK, Jobicy, Working Nomads, Himalayas, We Work Remotely, HN Who is hiring, WordPress Jobs, LaraJobs, Greenhouse, Lever and Ashby company boards)';

    public function handle(): int
    {
        $maxAge = (int)$this->option('days');
        $minScore = (int)$this->option('score');

        $this->line('Fetching free remote job sources…');
        $sourceFns = [
            ['Remotive', fn () => $this->remotive()],
            ['RemoteOK', fn () => $this->remoteok()],
            ['Jobicy', fn () => $this->jobicy()],
            ['Working Nomads', fn () => $this->workingNomads()],
            ['Himalayas', fn () => $this->himalayas()],
            ['We Work Remotely', fn () => $this->weWorkRemotely()],
            ['HN Who is hiring', fn () => $this->hackerNewsHiring()],
            ['WordPress Jobs', fn () => $this->wordpressJobs()],
            ['LaraJobs', fn () => $this->laraJobs()],
            ['Greenhouse boards', fn () => $this->greenhouseBoards()],
            ['Lever boards', fn () => $this->leverBoards()],
            ['Ashby boards', fn () => $this->ashbyBoards()],
        ];

        $all = [];
        foreach ($sourceFns as [$name, $fn]) {
            try {
                $jobs = $fn();
                foreach ($jobs as $job) {
                    if (!is_array($job) || empty($job['title']) || empty($job['url'])) continue;
                    if (empty($job['source'])) $job['source'] = $name;
                    $all[] = $job;
                }
                $this->line("  ok {$name}: " . count($jobs));
            } catch (\Throwable $err) {
                $this->warn("  ! {$name}: " . $err->getMessage() . ' @ ' . basename($err->getFile()) . ':' . $err->getLine());
            }
        }

        $this->line('Fetched ' . count($all) . ' raw jobs. Filtering…');

        $seen = [];
        $kept = [];
        $classifier = new RegionClassifier();
        $fit = new RoleFit();
        $ats = new AtsLocation();
        $atsCache = $this->loadAtsCache();
        $regionLocked = 0;
        $regionReasons = [];
        $outsideStack = 0;
        $seniorListed = 0;
        $outsideReasons = [];
        $atsChecked = 0;
        $atsRead = 0;
        foreach ($all as $job) {
            $key = $this->normalizeKey($job);
            if (isset($seen[$key])) continue;
            $seen[$key] = true;

            $age = $this->daysAgo($job['posted'] ?? null);
            if ($age > $maxAge) continue;

            $title = $this->decode((string)($job['title'] ?? ''));
            $job['title'] = $title;
            $job['company'] = $this->decode((string)($job['company'] ?? ''));
            if (!preg_match(self::TECH_TITLE, $title) || preg_match(self::EXCLUDE_TITLE, $title)) continue;

            $family = $this->roleFamily($title, (string)($job['tags'] ?? ''), substr((string)($job['text'] ?? ''), 0, 1500));
            if (!$family) continue;
            if (preg_match(self::TITLE_REGION_LOCK, $title)) continue;

            $level = $this->levelOf($title, (string)($job['text'] ?? ''));
            // Senior roles are kept too; the score ranks them below junior/mid.

            [$region, $reason] = $classifier->classify(
                (string)($job['location'] ?? ''),
                (string)($job['text'] ?? ''),
                $title,
                (string)($job['hq'] ?? '')
            );
            if ($region === RegionClassifier::NO) {
                $regionLocked++;
                $regionReasons[$reason] = ($regionReasons[$reason] ?? 0) + 1;
                continue;
            }

            // Outside the core PHP/Laravel/Node/TypeScript stack: keep the role,
            // rank it below core matches, and badge it in the UI (see below).
            [$fitState, $fitReason] = $fit->classify($title, (string)($job['text'] ?? ''));
            $outsideCore = $fitState === RoleFit::MISMATCH;
            if ($outsideCore) {
                $outsideStack++;
                $outsideReasons[$fitReason] = ($outsideReasons[$fitReason] ?? 0) + 1;
            }

            // The feed's region is often vague ("Remote"). The apply page is the
            // employer's own statement, so read it once and let it win.
            // LaraJobs already carries a structured country list, so skip it.
            if ($atsChecked < 40 && ($job['source'] ?? '') !== 'LaraJobs') {
                $atsChecked++;
                $atsLocation = $this->atsLocation($ats, $atsCache, (string)$job['url']);
                if ($atsLocation !== null) {
                    $atsRead++;
                    [$atsRegion, $atsReason] = $classifier->classify($atsLocation, '', $title, '');
                    if ($atsRegion === RegionClassifier::NO) {
                        $regionLocked++;
                        $reason = 'apply page: ' . $atsReason;
                        $regionReasons[$reason] = ($regionReasons[$reason] ?? 0) + 1;
                        continue;
                    }
                    if ($region === RegionClassifier::CHECK && $atsRegion !== RegionClassifier::CHECK) {
                        $region = $atsRegion;
                        $reason = 'apply page: ' . $atsReason;
                    }
                    $job['atsLocation'] = $atsLocation;
                }
            }

            $score = $this->scoreJob($job, $family, $level, $region);
            if ($outsideCore) $score -= 15;
            if ($score < $minScore) continue;

            $job['family'] = $family;
            $job['level'] = $level;
            $job['region'] = $region;
            $job['regionReason'] = $reason;
            $job['score'] = $score;
            $job['ageDays'] = (int)round($age);
            $job['stackFit'] = $outsideCore ? 'outside' : 'core';
            $job['stackReason'] = $outsideCore ? $fitReason : '';
            if ($level === 'senior') $seniorListed++;
            $kept[] = $job;
        }

        usort($kept, fn ($a, $b) => $b['score'] <=> $a['score'] ?: $a['ageDays'] <=> $b['ageDays']);

        $counts = [];
        foreach (self::FAMILY_ORDER as $f) {
            $counts[$f] = count(array_filter($kept, fn ($j) => $j['family'] === $f));
        }

        $this->saveAtsCache($atsCache);

        $this->writeOutputs($kept, array_column($sourceFns, 0), $maxAge, $counts, [
            'fetched' => count($all),
            'regionLocked' => $regionLocked,
            'regionReasons' => $regionReasons,
            'outsideStack' => $outsideStack,
            'outsideReasons' => $outsideReasons,
            'seniorListed' => $seniorListed,
            'atsChecked' => $atsChecked,
            'atsRead' => $atsRead,
        ]);

        $this->line('');
        $this->line('Kept ' . count($kept) . ' roles.');
        $this->line('Dropped ' . $regionLocked . ' roles as region-locked.');
        $this->line('Listed ' . $outsideStack . ' roles outside the core stack (ranked below core matches).');
        $this->line('Listed ' . $seniorListed . ' senior roles (ranked below junior/mid).');
        $this->line('Read the apply page for ' . $atsChecked . ' roles; ' . $atsRead . ' stated a location.');
        foreach (self::FAMILY_ORDER as $f) $this->line('  ' . self::FAMILY_LABEL[$f] . ': ' . $counts[$f]);
        $this->line('');
        $this->line('Wrote ' . base_path('out/shortlist.md'));
        $this->line('Wrote ' . base_path('out/shortlist.csv'));
        $this->line('Wrote ' . base_path('out/all.json'));
        return 0;
    }

    /* ------------------------------------------------------------------ */
    /* Sources                                                             */
    /* ------------------------------------------------------------------ */

    private function getJson(string $url, int $timeout = 25): array
    {
        $res = Http::timeout($timeout)->withHeaders(['User-Agent' => self::UA, 'Accept' => 'application/json'])->get($url);
        if (!$res->ok()) throw new \RuntimeException('HTTP ' . $res->status());
        $data = $res->json();
        return is_array($data) ? $data : [];
    }

    private function getText(string $url): string
    {
        $res = Http::timeout(25)->withHeaders(['User-Agent' => self::UA])->get($url);
        if (!$res->ok()) throw new \RuntimeException('HTTP ' . $res->status());
        $body = $res->body();
        return is_string($body) ? $body : '';
    }

    /** The official WordPress job board, an RSS feed of WordPress/PHP gigs. */
    private function wordpressJobs(): array
    {
        $xml = $this->getText('https://jobs.wordpress.net/feed/?post_type=job_listing');
        preg_match_all('/<item>[\s\S]*?<\/item>/i', $xml, $m);
        $items = [];
        foreach ($m[0] as $raw) {
            $pick = fn ($tag) => $this->pickTag($raw, $tag);
            $text = $this->strip($pick('description') . ' ' . $pick('content:encoded'));
            // The body often starts "Remote work Flexible working hours…"; keep only the
            // location phrase itself so the table doesn't show a whole paragraph.
            $location = '';
            if (preg_match('/\b(remote(?:ly)?(?:\s*[\(\-–]\s*[A-Za-z ,\/]{2,30}\))?|anywhere(?:\s+in\s+the\s+world)?|worldwide)\b/i', $text, $wm)) {
                $location = trim(preg_replace('/\s+/', ' ', $wm[0]) ?? $wm[0]);
            }
            $items[] = [
                'source' => 'WordPress Jobs',
                'title' => $pick('title'),
                'company' => '',
                'location' => $location,
                'url' => $pick('link'),
                'posted' => $this->toIso($pick('pubDate')),
                'tags' => 'wordpress php',
                'text' => $text,
                'salary' => '',
            ];
        }
        return $items;
    }

    /**
     * LaraJobs publishes its whole board as embedded JSON on the homepage.
     * The headline record says where the job is; only the few roles that pass
     * the region filter get their body fetched for the stack check.
     */
    private function laraJobs(): array
    {
        $jobs = LaraJobsFeed::extract($this->getText('https://larajobs.com/'));

        $fetched = 0;
        foreach ($jobs as &$job) {
            if ($fetched >= 15) break;
            if ($job['details'] === '' || $job['location'] === '') continue;
            if (!preg_match('/\b(?:nigeria|africa|worldwide|emea)\b/i', $job['location'])) continue;

            try {
                $detail = $this->getText($job['details']);
            } catch (\Throwable $err) {
                continue;
            }

            $text = $this->strip($detail);
            if ($text !== '') {
                $job['text'] = $text;
                $fetched++;
            }
        }
        unset($job);

        return $jobs;
    }

    /** Company career boards hosted on Greenhouse (public board API, no key). */
    private function greenhouseBoards(): array
    {
        $out = [];
        foreach (Boards::GREENHOUSE as $token => $company) {
            try {
                $payload = $this->getJson("https://boards-api.greenhouse.io/v1/boards/{$token}/jobs?content=true", 90);
                $out = array_merge($out, Boards::greenhouse($payload, $company));
            } catch (\Throwable $err) {
                $this->warn("  ! Greenhouse {$token}: " . $err->getMessage());
            }
        }

        return $out;
    }

    /** Company career boards hosted on Lever (public postings API, no key). */
    private function leverBoards(): array
    {
        $out = [];
        foreach (Boards::LEVER as $slug => $company) {
            try {
                $payload = $this->getJson("https://api.lever.co/v0/postings/{$slug}?mode=json", 90);
                $out = array_merge($out, Boards::lever($payload, $company));
            } catch (\Throwable $err) {
                $this->warn("  ! Lever {$slug}: " . $err->getMessage());
            }
        }

        return $out;
    }

    /** Company career boards hosted on Ashby (public posting API, no key). */
    private function ashbyBoards(): array
    {
        $out = [];
        foreach (Boards::ASHBY as $name => $company) {
            try {
                $payload = $this->getJson("https://api.ashbyhq.com/posting-api/job-board/{$name}", 90);
                $out = array_merge($out, Boards::ashby($payload, $company));
            } catch (\Throwable $err) {
                $this->warn("  ! Ashby {$name}: " . $err->getMessage());
            }
        }

        return $out;
    }

    /** RSS item field extractor (shared by WordPress Jobs and We Work Remotely). */
    private function pickTag(string $raw, string $tag): string
    {
        if (!preg_match('/<' . $tag . '[^>]*>([\s\S]*?)<\/' . $tag . '>/i', $raw, $m)) return '';
        return trim(preg_replace('/<!\[CDATA\[|\]\]>/', '', $m[1] ?? ''));
    }

    /** We Work Remotely RSS feeds, one per role family. */
    private function weWorkRemotely(): array
    {
        $out = [];
        foreach (['remote-programming-jobs', 'remote-full-stack-programming-jobs', 'remote-front-end-programming-jobs', 'remote-back-end-programming-jobs'] as $feed) {
            try {
                $xml = $this->getText('https://weworkremotely.com/categories/' . $feed . '.rss');
                preg_match_all('/<item>[\s\S]*?<\/item>/i', $xml, $m);
                foreach ($m[0] as $raw) {
                    $pick = fn ($tag) => $this->pickTag($raw, $tag);
                    $title = $pick('title');
                    $parts = explode(':', $title);
                    $company = array_shift($parts);
                    $hasRest = count($parts) > 0;
                    $hq = '';
                    $decoded = html_entity_decode($pick('description'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    if (preg_match('/<strong>Headquarters:<\/strong>\s*([^<]{0,120})/i', $decoded, $hm)) {
                        $hq = trim((string)(preg_split('/\s+About\s+|\r?\n/u', $hm[1], 2)[0] ?? $hm[1]));
                        $hq = trim(str_replace("\u{00A0}", ' ', $hq));
                    }
                    $desc = $this->strip($pick('description'));
                    $out[] = [
                        'source' => 'We Work Remotely',
                        'title' => $hasRest ? trim(implode(':', $parts)) : $title,
                        'company' => $hasRest ? trim((string)$company) : '',
                        'location' => $pick('region'),
                        'hq' => $hq,
                        'url' => $pick('link'),
                        'posted' => $this->toIso($pick('pubDate')),
                        'tags' => $pick('category'),
                        'text' => $desc,
                        'salary' => '',
                    ];
                }
            } catch (\Throwable $err) {
                $this->warn('  ! We Work Remotely ' . $feed . ': ' . $err->getMessage());
            }
        }
        return $out;
    }

    private function remotive(): array
    {
        $data = $this->getJson('https://remotive.com/api/remote-jobs?category=software-dev');
        return array_map(fn ($j) => [
            'source' => 'Remotive',
            'title' => $j['title'],
            'company' => $j['company_name'],
            'location' => $j['candidate_required_location'],
            'url' => $j['url'],
            'posted' => $this->toIso($j['publication_date'] ?? null),
            'tags' => implode(', ', $j['tags'] ?? []),
            'text' => $this->strip($j['description'] ?? ''),
            'salary' => $j['salary'] ?? '',
        ], array_is_list($data) ? $data : ($data['jobs'] ?? []));
    }

    private function remoteok(): array
    {
        $data = $this->getJson('https://remoteok.com/api');
        $out = [];
        foreach (array_is_list($data) ? $data : [] as $j) {
            if (!is_array($j) || empty($j['position'])) continue;
            $url = $j['url'] ?: ($j['apply_url'] ?? '');
            $salary = ($j['salary_min'] ?? null) ? trim((string)($j['salary_min'] . '-' . ($j['salary_max'] ?? ''))) : '';
            $out[] = [
                'source' => 'RemoteOK',
                'title' => $j['position'],
                'company' => $j['company'],
                'location' => $j['location'],
                'url' => $url,
                'posted' => $this->toIso($j['date'] ?? null),
                'tags' => implode(', ', $j['tags'] ?? []),
                'text' => $this->strip($j['description'] ?? ''),
                'salary' => $salary,
            ];
        }
        return $out;
    }

    /** Two queries: everything open anywhere, plus the WordPress tag (thin but real). */
    private function jobicy(): array
    {
        $out = [];
        foreach (['?count=50&geo=anywhere', '?count=50&tag=wordpress'] as $query) {
            $cursor = '';
            for ($page = 0; $page < 4; $page++) {
                $url = 'https://jobicy.com/api/v2/remote-jobs' . $query . ($cursor ? '&cursor=' . urlencode($cursor) : '');
                $data = $this->getJson($url);
                $jobs = $data['jobs'] ?? [];
                foreach ($jobs as $j) {
                    $text = $this->toStr($j['jobDescription'] ?? '');
                    if ($text === '') $text = $this->toStr($j['jobExcerpt'] ?? '');
                    $out[] = [
                        'source' => 'Jobicy',
                        'title' => $this->toStr($j['jobTitle'] ?? ''),
                        'company' => $this->toStr($j['companyName'] ?? ''),
                        'location' => $this->toStr($j['jobGeo'] ?? ''),
                        'url' => $this->toStr($j['url'] ?? ''),
                        'posted' => $this->toIso($j['pubDate'] ?? null),
                        'tags' => trim($this->toStr($j['jobIndustry'] ?? '') . ' ' . $this->toStr($j['jobLevel'] ?? '')),
                        'text' => $this->strip($text),
                        'salary' => '',
                    ];
                }
                if (empty($data['nextCursor']) || empty($jobs)) break;
                $cursor = $data['nextCursor'];
            }
        }
        return $out;
    }

    private function workingNomads(): array
    {
        $data = $this->getJson('https://www.workingnomads.com/api/exposed_jobs/');
        $jobs = array_is_list($data) ? $data : ($data['jobs'] ?? []);
        return array_map(fn ($j) => [
            'source' => 'Working Nomads',
            'title' => $this->toStr($j['title']),
            'company' => $this->toStr($j['company_name']),
            'location' => $this->toStr($j['location']),
            'url' => $this->toStr($j['url']),
            'posted' => $this->toIso($j['pub_date'] ?? null),
            'tags' => trim($this->toStr($j['category_name'] ?? '') . ' ' . (is_array($j['tags'] ?? null) ? implode(', ', $j['tags']) : $this->toStr($j['tags'] ?? ''))),
            'text' => $this->strip($this->toStr($j['description'] ?? '')),
            'salary' => '',
        ], $jobs);
    }

    /** Himalayas paginates 20 at a time and states each job's allowed countries. */
    private function himalayas(): array
    {
        $out = [];
        for ($offset = 0; $offset < 120; $offset += 20) {
            $data = $this->getJson('https://himalayas.app/jobs/api?limit=20&offset=' . $offset);
            $jobs = $data['jobs'] ?? [];
            foreach ($jobs as $j) {
                $secs = $j['pubDate'] ?? 0;
                $posted = (is_numeric($secs) && $secs > 0) ? gmdate('Y-m-d\TH:i:s.000\Z', (int)$secs) : null;
                $tags = array_map(fn ($t) => $this->toStr($t), array_merge((array)($j['parentCategories'] ?? []), (array)($j['categories'] ?? []), [$j['seniority'] ?? '']));
                $salary = ($j['minSalary'] ?? null)
                    ? trim($this->toStr($j['minSalary']) . '-' . $this->toStr($j['maxSalary'] ?? '') . ' ' . $this->toStr($j['salaryPeriod'] ?? ''))
                    : '';
                $out[] = [
                    'source' => 'Himalayas',
                    'title' => $this->toStr($j['title']),
                    'company' => $this->toStr($j['companyName']),
                    'location' => implode(', ', (array)($j['locationRestrictions'] ?? [])),
                    'url' => $this->toStr($j['applicationLink'] ?? '') ?: $this->toStr($j['guid'] ?? ''),
                    'posted' => $posted,
                    'tags' => implode(', ', $tags),
                    'text' => $this->strip(($j['description'] ?? '') ?: ($j['excerpt'] ?? '')),
                    'salary' => $salary,
                ];
            }
            if (count($jobs) < 20) break;
        }
        return $out;
    }

    /**
     * Hacker News "Ask HN: Who is hiring?" — the startup-heavy thread posted on
     * the 1st of every month. Free, no key, via Algolia's public search API.
     * Each comment is usually "Company | Role | Location | REMOTE | ...".
     */
    private function hackerNewsHiring(): array
    {
        $stories = $this->getJson('https://hn.algolia.com/api/v1/search_by_date?query=%22Ask%20HN%3A%20Who%20is%20hiring%3F%22&tags=story&hitsPerPage=10');
        $story = null;
        foreach ($stories['hits'] ?? [] as $h) {
            if (preg_match('/^Ask HN: Who is hiring\?/i', (string)($h['title'] ?? ''))) {
                $story = $h;
                break;
            }
        }
        if (!$story) return [];

        $res = $this->getJson('https://hn.algolia.com/api/v1/search?tags=comment,story_' . $story['objectID'] . '&hitsPerPage=1000');
        $out = [];
        foreach ($res['hits'] ?? [] as $h) {
            if (empty($h['comment_text']) || (string)($h['parent_id'] ?? '') !== (string)$story['objectID']) continue;
            $commentText = (string)$h['comment_text'];
            $firstBlock = $this->strip((preg_split('/<p>/i', $commentText, 2)[0] ?? ''));
            if (!$firstBlock) $firstBlock = $this->strip($commentText);
            $parts = [];
            foreach (explode('|', $firstBlock) as $p) {
                if (trim($p) !== '') $parts[] = trim($p);
            }
            if (count($parts) < 3) continue;
            if (preg_match('/[?]$/', $firstBlock)) continue;
            // Remote only: skip clearly on-site or hybrid posts that never mention remote.
            if (preg_match('/\b(on-?site|in[-\s]?person|hybrid)\b/i', $firstBlock) && !preg_match('/remote/i', $firstBlock)) continue;

            $regionM = [];
            preg_match('/\b(remote|hybrid|on-?site)\b[^|,;.]{0,60}/i', $firstBlock, $regionM);
            $salaryM = [];
            preg_match('/\$[\d,.]+k?[^|,;.]{0,30}/i', $firstBlock, $salaryM);
            $out[] = [
                'source' => 'HN Who is hiring',
                'title' => substr(trim((string)($parts[1] ?? '')) ?: implode(' | ', array_slice($parts, 0, 3)), 0, 160),
                'company' => substr(trim((string)($parts[0] ?? '')), 0, 80),
                'location' => $regionM ? $regionM[0] : '',
                'url' => 'https://news.ycombinator.com/item?id=' . $h['objectID'],
                'posted' => $this->toIso($h['created_at'] ?? null),
                'tags' => '',
                'text' => $this->strip($commentText),
                'salary' => $salaryM ? $salaryM[0] : '',
            ];
        }
        return $out;
    }

    /* ------------------------------------------------------------------ */
    /* Filtering and scoring                                               */
    /* ------------------------------------------------------------------ */

    /** First matching family wins. */
    private function roleFamily(string $title, string $tags, string $text): ?string
    {
        foreach (self::ROLE_PATTERNS as [$family, $re]) if (preg_match($re, $title)) return $family;
        foreach (self::ROLE_PATTERNS as [$family, $re]) if (preg_match($re, $tags)) return $family;
        if (preg_match('/\b(software engineer|software developer|web developer|platform engineer|product engineer)\b/i', $title)) {
            $body = substr($text, 0, 1200);
            foreach (self::ROLE_PATTERNS as [$family, $re]) if (preg_match($re, $body)) return $family;
        }
        return null;
    }

    private function levelOf(string $title, string $text): string
    {
        $hay = $title . ' ' . substr($text, 0, 400);
        if (preg_match(self::INTERN, $title)) return 'intern';
        if (preg_match(self::JUNIOR, $title)) return 'junior';
        if (preg_match(self::SENIOR, $title)) return 'senior';
        if (preg_match(self::INTERN, $hay)) return 'intern';
        if (preg_match(self::JUNIOR, $hay)) return 'junior';
        return 'mid'; // unlabelled roles are most often mid-level
    }

    private function scoreJob(array $job, string $family, string $level, string $region): int
    {
        $score = 0;
        $score += ['africa' => 55, 'worldwide' => 45, 'check' => 15, 'no' => 0][$region] ?? 0;
        $score += ['intern' => 25, 'junior' => 20, 'mid' => 15, 'senior' => 0][$level] ?? 0;
        $age = $this->daysAgo($job['posted'] ?? null);
        $score += $age <= 3 ? 15 : ($age <= 7 ? 12 : ($age <= 14 ? 8 : ($age <= 30 ? 4 : 0)));
        if ($family === 'wordpress') $score += 3;
        if ($family === 'web') $score += 5;
        if (preg_match('/nigeria/i', (string)($job['location'] ?? '') . ' ' . substr((string)($job['text'] ?? ''), 0, 800))) $score += 10;
        return $score;
    }

    private function normalizeKey(array $job): string
    {
        $key = strtolower((string)($job['title'] ?? '') . '|' . (string)($job['company'] ?? ''));
        return trim((string)(preg_replace('/[^a-z0-9]+/', ' ', $key) ?? $key));
    }

    private function daysAgo($iso): float
    {
        if (!$iso) return 999.0;
        try {
            $d = new \DateTimeImmutable($iso);
        } catch (\Exception $e) {
            return 999.0;
        }
        return (microtime(true) - $d->getTimestamp()) / 86400.0;
    }

    /**
     * Normalize HTML to readable plain text for the `text` field used by the
     * family/level/region classifiers.
     */
    /** Decode entities in short fields such as titles and company names. */
    private function decode(string $value): string
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = str_replace("\u{00A0}", ' ', $value);
        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    private function strip(string $html): string
    {
        $html = preg_replace('/<script[\s\S]*?<\/script>/i', ' ', $html);
        $html = preg_replace('/<style[\s\S]*?<\/style>/i', ' ', $html);
        // Descriptions are often entity-encoded HTML, so decode before removing tags.
        $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $html = preg_replace('/<[^>]+>/', ' ', $html);
        $html = str_replace("\u{00A0}", ' ', (string)$html);
        $html = preg_replace('/\s+/u', ' ', (string)$html);
        return trim((string)$html);
    }

    /** ISO-8601 UTC timestamp (matches JS `toISOString()`), or null when unparseable. */
    private function toIso($value): ?string
    {
        if (!$value) return null;
        if (is_numeric($value)) {
            $secs = (int)$value;
            return $secs > 0 ? gmdate('Y-m-d\TH:i:s.000\Z', $secs) : null;
        }
        try {
            $d = new \DateTimeImmutable($value);
        } catch (\Exception $e) {
            return null;
        }
        return $d->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.000\Z');
    }

    /** JS-style string coercion: null/undefined -> '', arrays -> comma-joined. */
    private function toStr($v): string
    {
        if ($v === null) return '';
        if (is_array($v)) return implode(',', array_map(fn ($x) => $this->toStr($x), $v));
        return (string)$v;
    }

    /* ------------------------------------------------------------------ */
    /* Apply-page location                                                 */
    /* ------------------------------------------------------------------ */

    /** Cache apply-page lookups so re-runs do not hammer the same ATS. */
    private const ATS_TTL = 604800;

    private function loadAtsCache(): array
    {
        $file = base_path('out/ats-cache.json');
        if (!is_file($file)) return [];

        $data = json_decode((string)@file_get_contents($file), true);

        return is_array($data) ? $data : [];
    }

    private function saveAtsCache(array $cache): void
    {
        $out = base_path('out');
        if (!is_dir($out)) @mkdir($out, 0777, true);

        // Keep the file small: the newest 500 lookups only.
        uasort($cache, fn ($a, $b) => ($b['at'] ?? 0) <=> ($a['at'] ?? 0));
        $cache = array_slice($cache, 0, 500, true);

        file_put_contents("$out/ats-cache.json", (string)(json_encode($cache, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)));
    }

    private function atsLocation(AtsLocation $ats, array &$cache, string $url): ?string
    {
        if ($url === '') return null;

        $hit = $cache[$url] ?? null;
        if (is_array($hit) && (int)($hit['at'] ?? 0) > time() - self::ATS_TTL) {
            return ($hit['location'] ?? null) ?: null;
        }

        try {
            $location = $ats->sniff($url);
        } catch (\Throwable $err) {
            $location = null;
        }

        $cache[$url] = ['at' => time(), 'location' => $location];

        return $location;
    }

    /* ------------------------------------------------------------------ */
    /* Output writers                                                      */
    /* ------------------------------------------------------------------ */

    private function writeOutputs(array $kept, array $sourceNames, int $maxAge, array $counts, array $stats): void
    {
        $out = base_path('out');
        if (!is_dir($out)) @mkdir($out, 0777, true);

        // out/meta.json — how many roles were seen and why they were dropped.
        arsort($stats['regionReasons']);
        arsort($stats['outsideReasons']);
        file_put_contents("$out/meta.json", (string)(json_encode([
            'generatedAt' => gmdate('c'),
            'fetched' => $stats['fetched'],
            'kept' => count($kept),
            'regionLocked' => $stats['regionLocked'],
            'regionLockedReasons' => array_slice($stats['regionReasons'], 0, 8, true),
            'outsideStack' => $stats['outsideStack'],
            'outsideStackReasons' => array_slice($stats['outsideReasons'], 0, 8, true),
            'seniorListed' => $stats['seniorListed'] ?? 0,
            'atsChecked' => $stats['atsChecked'],
            'atsLocationRead' => $stats['atsRead'],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)));

        // out/all.json — every normalized job.
        file_put_contents("$out/all.json", (string)(json_encode($kept, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)));

        // out/shortlist.csv — one row per job.
        $csv = [implode(',', ['score', 'family', 'level', 'region', 'title', 'company', 'location', 'posted', 'age_days', 'source', 'salary', 'url'])];
        foreach ($kept as $j) {
            $csv[] = implode(',', array_map(fn ($v) => self::csvCell($v), [
                $j['score'], $j['family'], $j['level'], $j['region'], $j['title'], $j['company'],
                $j['location'], $j['posted'] ?? '', $j['ageDays'], $j['source'], $j['salary'] ?? '', $j['url'],
            ]));
        }
        file_put_contents("$out/shortlist.csv", implode("\n", $csv));

        // out/shortlist.md — human-readable, ranked, grouped by role family.
        $lines = [];
        $lines[] = "# Worldwide remote roles — AI, full-stack, frontend, backend, WordPress, web design";
        $lines[] = '';
        $lines[] = 'Generated ' . gmdate('Y-m-d') . ' from ' . implode(', ', $sourceNames) . '.';
        $lines[] = count($kept) . ' roles kept: all levels, worldwide/Africa/check-region, posted in the last ' . $maxAge . ' days.';
        $lines[] = $stats['regionLocked'] . ' roles were dropped because they require work authorization outside Africa.';
        $lines[] = $stats['outsideStack'] . ' roles are outside the core PHP/Laravel, Node.js and TypeScript stack and are ranked below core-stack matches.';
        $lines[] = '';
        $lines[] = 'Region key: **Africa** = explicitly open to Africa/Nigeria, **Worldwide** = anywhere, **Check** = region unclear — read before applying.';
        $lines[] = '';
        $lines[] = '| Family | Roles |';
        $lines[] = '|---|---|';
        foreach (self::FAMILY_ORDER as $f) $lines[] = '| ' . self::FAMILY_LABEL[$f] . ' | ' . $counts[$f] . ' |';
        $lines[] = '';
        foreach (self::FAMILY_ORDER as $family) {
            $jobs = array_values(array_filter($kept, fn ($j) => $j['family'] === $family));
            if (!$jobs) continue;
            $lines[] = '## ' . self::FAMILY_LABEL[$family] . ' (' . count($jobs) . ')';
            $lines[] = '';
            $i = 0;
            foreach ($jobs as $j) {
                if (++$i > 40) break;
                $posted = $j['posted'] ? substr((string)$j['posted'], 0, 10) : 'date unknown';
                $lines[] = '- **[' . $j['title'] . '](' . $j['url'] . ')** — ' . ($j['company'] ?: 'unknown company') . ' · ' . ($j['location'] ?: 'location unknown') . ' · ' . self::REGION_LABEL[$j['region']] . ' · ' . $j['level'] . ' · ' . $posted . ' · score ' . $j['score'];
            }
            $lines[] = '';
        }
        $lines[] = '---';
        $lines[] = '';
        $lines[] = 'Every row is also in `shortlist.csv` and `all.json`.';
        file_put_contents("$out/shortlist.md", implode("\n", $lines));
    }

    /** Escape a CSV cell: fields are quoted, embedded quotes doubled, newlines replaced. */
    private static function csvCell($value): string
    {
        $s = (string)($value ?? '');
        $s = preg_replace('/\r?\n/', ' ', $s) ?? $s;
        $s = str_replace('"', '""', $s);
        return '"' . $s . '"';
    }
}
