<?php

namespace Tests\Unit;

use App\Support\Boards;
use PHPUnit\Framework\TestCase;

class BoardsTest extends TestCase
{
    public function test_greenhouse_maps_fields_and_strips_content_html(): void
    {
        $payload = [
            'jobs' => [[
                'title' => 'Software Engineer, Backend',
                'company_name' => 'GitLab',
                'location' => ['name' => 'Remote - Worldwide'],
                'absolute_url' => 'https://boards.greenhouse.io/gitlab/jobs/123',
                'updated_at' => '2026-12-20T10:00:00Z',
                'departments' => [['name' => 'Engineering']],
                'content' => '&lt;p&gt;Build Laravel and PHP services.&lt;/p&gt;',
            ]],
        ];

        $jobs = Boards::greenhouse($payload, 'Fallback Co');

        $this->assertCount(1, $jobs);
        $this->assertSame('Software Engineer, Backend', $jobs[0]['title']);
        $this->assertSame('GitLab', $jobs[0]['company']);
        $this->assertSame('GitLab', $jobs[0]['source']);
        $this->assertSame('Remote - Worldwide', $jobs[0]['location']);
        $this->assertSame('https://boards.greenhouse.io/gitlab/jobs/123', $jobs[0]['url']);
        $this->assertSame('2026-12-20T10:00:00Z', $jobs[0]['posted']);
        $this->assertStringContainsString('Engineering', $jobs[0]['tags']);
        $this->assertStringContainsString('Build Laravel and PHP services.', $jobs[0]['text']);
        $this->assertStringNotContainsString('<p>', $jobs[0]['text']);
    }

    public function test_greenhouse_handles_missing_or_malformed_jobs(): void
    {
        $this->assertSame([], Boards::greenhouse([], 'Fallback Co'));
        $this->assertSame([], Boards::greenhouse(['jobs' => 'nope'], 'Fallback Co'));
        $this->assertSame([], Boards::greenhouse(['jobs' => ['junk', 42]], 'Fallback Co'));
    }

    public function test_lever_maps_fields_and_epoch_date(): void
    {
        $payload = [[
            'text' => 'Backend Engineer',
            'categories' => [
                'location' => 'Remote',
                'team' => 'Engineering',
                'department' => 'Software',
                'commitment' => 'Full-time',
            ],
            'descriptionPlain' => '<p>Build APIs with Node.js.</p>',
            'createdAt' => 1797000000000,
            'hostedUrl' => 'https://jobs.lever.co/rover/abc',
            'applyUrl' => 'https://jobs.lever.co/rover/abc/apply',
        ]];

        $jobs = Boards::lever($payload, 'Rover');

        $this->assertCount(1, $jobs);
        $this->assertSame('Backend Engineer', $jobs[0]['title']);
        $this->assertSame('Rover', $jobs[0]['company']);
        $this->assertSame('Remote', $jobs[0]['location']);
        $this->assertSame('https://jobs.lever.co/rover/abc', $jobs[0]['url']);
        $this->assertNotEmpty($jobs[0]['posted']);
        $this->assertStringContainsString('T', $jobs[0]['posted']);
        $this->assertStringContainsString('Engineering', $jobs[0]['tags']);
        $this->assertStringContainsString('Build APIs with Node.js.', $jobs[0]['text']);
    }

    public function test_lever_handles_empty_payload(): void
    {
        $this->assertSame([], Boards::lever([], 'Rover'));
        $this->assertSame([], Boards::lever(['junk'], 'Rover'));
    }

    public function test_ashby_maps_fields(): void
    {
        $payload = ['jobs' => [[
            'title' => 'AI Engineer',
            'team' => 'Engineering',
            'department' => 'Product',
            'employmentType' => 'FullTime',
            'location' => 'Remote',
            'descriptionPlain' => 'Build agents with TypeScript.',
            'publishedAt' => '2026-12-01T09:00:00.000Z',
            'jobUrl' => 'https://jobs.ashbyhq.com/mastra/xyz',
            'applyUrl' => 'https://jobs.ashbyhq.com/mastra/xyz/application',
        ]]];

        $jobs = Boards::ashby($payload, 'Mastra');

        $this->assertCount(1, $jobs);
        $this->assertSame('AI Engineer', $jobs[0]['title']);
        $this->assertSame('Mastra', $jobs[0]['company']);
        $this->assertSame('Remote', $jobs[0]['location']);
        $this->assertSame('https://jobs.ashbyhq.com/mastra/xyz', $jobs[0]['url']);
        $this->assertSame('2026-12-01T09:00:00.000Z', $jobs[0]['posted']);
        $this->assertStringContainsString('Engineering', $jobs[0]['tags']);
        $this->assertStringContainsString('Build agents with TypeScript.', $jobs[0]['text']);
    }

    public function test_ashby_handles_missing_jobs(): void
    {
        $this->assertSame([], Boards::ashby([], 'Mastra'));
        $this->assertSame([], Boards::ashby(['jobs' => 'nope'], 'Mastra'));
    }

    public function test_board_lists_match_probed_boards(): void
    {
        $this->assertCount(38, Boards::GREENHOUSE);
        $this->assertCount(5, Boards::LEVER);
        $this->assertCount(43, Boards::ASHBY);
    }
}
