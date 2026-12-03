<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Turns the shortlist into application packs.
 *
 * For each role it writes a tailored cover letter and the standard screening
 * answers, plus a browser script that prefills application forms from
 * apply/profile.json. Nothing is ever submitted automatically.
 *
 * Usage:
 *   php artisan apply:packs --top=10
 *   php artisan apply:packs --family=backend
 *   php artisan apply:packs --slug=supabase-storage-platform-engineer
 */
class ApplyPacksCommand extends Command
{
    protected $signature = 'apply:packs
        {--top=10 : How many roles to prepare}
        {--family= : Only prepare one role family}
        {--slug= : Only prepare one pack, by slug}';

    protected $description = 'Write cover letters and screening answers for shortlisted roles, plus a browser prefill script';

    /** A truthful, role-family-specific project paragraph. */
    private const PROJECTS = [
        'backend' => 'On the backend side, I built Book with Aphoe, a Laravel/MySQL booking marketplace that stops double bookings with transactional locking at the database layer, and I have integrated payment APIs with webhook handling on a live marketplace.',
        'fullstack' => 'Most recently I built shop-website: a React + Node/Express + Supabase shop with catalogue, cart, checkout, Google sign-in and Mailgun receipts, sharing one REST API with a PWA and an Expo app.',
        'frontend' => 'I rebuilt frontend sections for Mployus Group and wired them to a Laravel backend, and I built the React storefront for shop-website.',
        'ai' => 'I built Inside the Engine, a SQL engine you can watch run from tokens to B-tree pages, and at HNG15 I contributed to an AI agent issue tracker where agents submit pull requests with test proof and humans gate the merges.',
        'wordpress' => 'I maintained a live WordPress site for the Canadian Association for Supported Employment: modifying themes and plugins, running WP Engine staging-to-production deploys, and fixing WooCommerce issues.',
    ];

    /** Why this family, in one sentence. */
    private const WHY = [
        'backend' => 'is the kind of work I do best: APIs, data models and payment flows that have to hold up in production',
        'fullstack' => 'sits where I am strongest: a Laravel or Node backend with a frontend I can also own',
        'frontend' => 'is where I like to work: interfaces wired to a real backend, not mock data',
        'ai' => 'matches the AI product work I did at HNG15 and the systems thinking behind Inside the Engine',
        'wordpress' => 'builds on the WordPress and WooCommerce work I have already shipped for a live organisation',
    ];

    private const FAMILY_LABEL = [
        'ai' => 'AI / ML',
        'fullstack' => 'Full-stack',
        'frontend' => 'Frontend',
        'backend' => 'Backend',
        'wordpress' => 'WordPress',
    ];

    public function handle(): int
    {
        $profilePath = base_path('apply/profile.json');
        if (!is_file($profilePath)) {
            $this->error('Missing apply/profile.json — copy apply/profile.example.json and fill it in.');
            return self::FAILURE;
        }

        $profile = json_decode((string)file_get_contents($profilePath), true);
        if (!is_array($profile)) {
            $this->error('apply/profile.json is not valid JSON.');
            return self::FAILURE;
        }

        $jobsPath = base_path('out/all.json');
        if (!is_file($jobsPath)) {
            $this->error('Missing out/all.json — run php artisan radar first.');
            return self::FAILURE;
        }

        $jobs = json_decode((string)file_get_contents($jobsPath), true) ?: [];
        if (!$jobs) {
            $this->error('out/all.json is empty — run php artisan radar first.');
            return self::FAILURE;
        }

        usort($jobs, fn ($a, $b) => [$b['score'] ?? 0, $a['ageDays'] ?? 999] <=> [$a['score'] ?? 0, $b['ageDays'] ?? 999]);

        if ($family = $this->option('family')) {
            $jobs = array_values(array_filter($jobs, fn ($j) => ($j['family'] ?? '') === $family));
        }

        $packs = [];
        foreach ($jobs as $job) {
            $pack = $this->packFor($job);
            if ($slug = $this->option('slug')) {
                if ($pack['slug'] !== $slug) continue;
            }
            $packs[] = $pack;
            if (!$slug && count($packs) >= max(1, (int)$this->option('top'))) break;
        }

        if (!$packs) {
            $this->warn('No roles matched. Try a different --family or --slug.');
            return self::SUCCESS;
        }

        $root = base_path('apply');
        $this->writeAssist($root, $profile);

        foreach ($packs as $pack) {
            $dir = $root . '/packs/' . $pack['slug'];
            if (!is_dir($dir)) mkdir($dir, 0777, true);
            file_put_contents($dir . '/job.json', $this->json($pack['job']));
            file_put_contents($dir . '/cover-letter.md', $this->coverLetter($pack['job'], $profile));
            file_put_contents($dir . '/answers.md', $this->answers($pack['job'], $profile));
        }

        $this->writeIndex($root, $packs);

        $this->newLine();
        $this->info(count($packs) . ' pack(s) written to apply/packs/');
        $this->line('  apply/index.md       ranked checklist');
        $this->line('  apply/assist.js      browser prefill script (nothing is submitted)');
        $this->newLine();
        $this->line('Open a role, paste apply/assist.js into the browser console, review, then submit.');

        return self::SUCCESS;
    }

    /**
     * @return array{slug: string, job: array<string, mixed>}
     */
    private function packFor(array $job): array
    {
        $base = Str::slug(($job['company'] ?? '') . ' ' . ($job['title'] ?? ''));
        $base = trim(mb_substr($base, 0, 56), '-') ?: 'role';
        $slug = $base . '-' . substr(md5((string)($job['url'] ?? $base)), 0, 6);

        return ['slug' => $slug, 'job' => $job];
    }

    private function coverLetter(array $job, array $profile): string
    {
        $title = trim((string)($job['title'] ?? 'this role'));
        $company = trim((string)($job['company'] ?? ''));
        $family = (string)($job['family'] ?? 'backend');
        $greeting = $company !== '' ? 'Dear ' . $company . ' team,' : 'Hello,';
        $project = self::PROJECTS[$family] ?? self::PROJECTS['backend'];

        return "# Cover letter — {$title}\n\n"
            . $greeting . "\n\n"
            . "I'm applying for the **{$title}** role" . ($company !== '' ? " at {$company}" : '') . '. '
            . "I'm a backend-leaning full-stack developer in Lagos (UTC+1) with 3+ years shipping production "
            . "PHP/Laravel and Node.js — most recently AI product engineering at HNG15, where I finished as a finalist.\n\n"
            . $project . "\n\n"
            . "I work remotely and async by default, and I have shipped for teams in the UK, Canada and Nigeria, "
            . "so a few hours of overlap is easy to arrange. The work is at {$profile['portfolio']} and the code at {$profile['github']}.\n\n"
            . "I would be glad to walk through any of it.\n\n"
            . "Best regards,\n"
            . "{$profile['fullName']}\n"
            . "{$profile['email']} · {$profile['phone']} · {$profile['portfolio']}\n"
            . "CV: {$profile['cv']}\n";
    }

    private function answers(array $job, array $profile): string
    {
        $title = trim((string)($job['title'] ?? 'this role'));
        $family = (string)($job['family'] ?? 'backend');
        $why = self::WHY[$family] ?? self::WHY['backend'];
        $a = $profile['answers'];

        return "# Screening answers — {$title}\n\n"
            . "| Question | Answer |\n| --- | --- |\n"
            . "| Legally authorized to work in the US/UK/Canada/EU now? | No — I am in Nigeria and would need visa sponsorship. |\n"
            . "| Will you require sponsorship? | Yes. |\n"
            . "| Where are you based / timezone? | {$profile['city']}, {$profile['country']} — {$profile['timezone']}, remote and async-friendly. |\n"
            . "| Salary expectation | {$a['salary']} |\n"
            . "| Notice period | {$a['notice']} |\n"
            . "| Earliest start | {$a['startDate']} |\n"
            . "| Open to relocation? | {$a['relocate']} |\n"
            . "| How did you hear about us? | {$a['source']} (found via Job radar). |\n"
            . "| Links | {$profile['github']} · {$profile['portfolio']} · {$profile['cv']} |\n\n"
            . "## Why this role\n\n"
            . "The {$title} role {$why}. {$a['why']}\n\n"
            . "## Reusable answers\n\n"
            . "**How do you work remotely / async?** " . ($a['asyncRemote'] ?? '') . "\n\n"
            . (($a['openSource'] ?? '') !== '' ? "**Open source.** " . $a['openSource'] . "\n\n" : '')
            . "## Before you submit\n\n"
            . "- [ ] Attach the CV: {$profile['cv']}\n"
            . "- [ ] Check the legal and salary answers above against the form\n"
            . "- [ ] Replace any generic line with something specific to the company\n"
            . "- [ ] Read the posting once more for a take-home or portfolio requirement\n";
    }

    /**
     * @param array<int, array{slug: string, job: array<string, mixed>}> $packs
     */
    private function writeIndex(string $root, array $packs): void
    {
        $lines = [
            '# Application packs',
            '',
            'Generated ' . gmdate('Y-m-d') . ' from `out/all.json`. One folder per role: `cover-letter.md`, `answers.md`, `job.json`.',
            '',
            'To prefill a form: open the apply link, paste `apply/assist.js` into the browser console, review the highlighted fields, then submit yourself.',
            '',
            '| # | Role | Company | Family | Region | Score | Pack | Apply |',
            '| --- | --- | --- | --- | --- | --- | --- | --- |',
        ];

        foreach ($packs as $i => $pack) {
            $j = $pack['job'];
            $company = trim((string)($j['company'] ?? '')) ?: '—';
            $family = self::FAMILY_LABEL[$j['family'] ?? ''] ?? ($j['family'] ?? '—');
            $lines[] = sprintf(
                '| %d | %s | %s | %s | %s | %d | [pack](packs/%s/) | [apply](%s) |',
                $i + 1,
                $this->cell((string)($j['title'] ?? '')),
                $this->cell($company),
                $family,
                (string)($j['region'] ?? '—'),
                (int)($j['score'] ?? 0),
                $pack['slug'],
                (string)($j['url'] ?? '#')
            );
        }

        $lines[] = '';
        $lines[] = 'Status: add `[ ]` / `[x]` next to a row as you apply. Re-running the command regenerates the table.';

        file_put_contents($root . '/index.md', implode("\n", $lines) . "\n");
    }

    private function writeAssist(string $root, array $profile): void
    {
        $template = @file_get_contents($root . '/assist.template.js');
        if ($template === false) return;

        $json = json_encode($profile, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        file_put_contents(
            $root . '/assist.js',
            str_replace('__PROFILE_JSON__', (string)$json, $template)
        );
    }

    private function json(array $value): string
    {
        return (string)json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }

    /** Keep table cells from breaking the markdown table. */
    private function cell(string $value): string
    {
        return str_replace(['|', "\n"], ['\\|', ' '], $value);
    }
}
