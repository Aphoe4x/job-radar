<?php

namespace Tests\Unit;

use App\Support\LaraJobsFeed;
use PHPUnit\Framework\TestCase;

class LaraJobsFeedTest extends TestCase
{
    public function test_it_reads_embedded_jobs_and_locations(): void
    {
        $html = '<html><script>window.__JOBS__=['
            . '{"id":"a","title":"Full-Stack Developer","company":"Acme","remoteWorldwide":false,'
            . '"locations":[{"label":"Lagos, Lagos, Nigeria","country":"NG"}],'
            . '"skills":[{"label":"Laravel"},{"label":"React"}],'
            . '"postedOn":"2026-12-04","detailsUrl":"/jobs/acme-full-stack-1"},'
            . '{"id":"b","title":"Backend Engineer","company":"Globex","remoteWorldwide":true,'
            . '"locations":[{"label":"Germany","country":"DE"}],'
            . '"postedOn":"2026-12-03","detailsUrl":"/jobs/globex-backend-2"}'
            . '];</script></html>';

        $jobs = LaraJobsFeed::extract($html);

        $this->assertCount(2, $jobs);
        $this->assertSame('Full-Stack Developer', $jobs[0]['title']);
        $this->assertSame('Acme', $jobs[0]['company']);
        $this->assertSame('Nigeria', $jobs[0]['location']);
        $this->assertSame('https://larajobs.com/jobs/acme-full-stack-1', $jobs[0]['url']);
        $this->assertSame('Laravel, React', $jobs[0]['tags']);
        $this->assertSame('2026-12-04T00:00:00.000Z', $jobs[0]['posted']);
        $this->assertSame('Worldwide', $jobs[1]['location']);
    }

    public function test_it_dedupes_by_id(): void
    {
        $one = '{"id":"x","title":"Laravel Developer","company":"Acme","remoteWorldwide":true,"locations":[],"postedOn":"2026-12-04"}';

        $jobs = LaraJobsFeed::extract('<script>[' . $one . ',' . $one . ']</script>');

        $this->assertCount(1, $jobs);
    }

    public function test_it_handles_escaped_quotes_inside_strings(): void
    {
        $job = '{"id":"y","title":"Developer \\"Laravel\\"","company":"Acme","remoteWorldwide":true,"locations":[],"postedOn":"2026-12-04"}';

        $jobs = LaraJobsFeed::extract('<script>[' . $job . ']</script>');

        $this->assertCount(1, $jobs);
        $this->assertSame('Developer "Laravel"', $jobs[0]['title']);
    }
}
